import type { Product, Category, WPProduct, WPCategory } from "./types"

const WP_API_URL = (process.env.LEGACY_WP_API_URL || "").replace(/\/$/, "")
const CMS_API_URL = (process.env.CMS_API_URL || process.env.NEXT_PUBLIC_CMS_API_URL || "").replace(/\/$/, "")

type CmsProduct = Record<string, unknown> & {
  id: number
  name: string
  slug: string
  description?: string | null
  excerpt?: string | null
  regular_price: number | string
  sale_price?: number | string | null
  image_url?: string | null
  gallery?: { url: string; alt?: string }[] | null
  size_guide_url?: string | null
  material?: string | null
  is_bestseller?: number | boolean
  is_new_arrival?: number | boolean
  is_combo?: number | boolean
  thakur_type?: string | null
  rating?: number | string | null
  stock?: number | string
  seo_title?: string | null
  seo_description?: string | null
  canonical_url?: string | null
  noindex?: number | boolean
  updated_at?: string | null
  custom_fields?: Record<string, unknown> | null
  categories?: { id: number; name: string; slug: string }[] | null
  variants?: { id: number; name: string; regular_price: number | string; sale_price?: number | string | null; stock: number }[] | null
}

async function cmsRows<T>(resource: string): Promise<T[]> {
  const response = await fetch(`${CMS_API_URL}/public/${resource}`, { next: { revalidate: 60, tags: [`cms-${resource}`] } })
  if (!response.ok) throw new Error(`CMS request failed (${response.status})`)
  const payload = await response.json() as { data?: T[] }
  return Array.isArray(payload.data) ? payload.data : []
}

function cmsAssetUrl(value: string | null | undefined): string {
  if (!value) return ""
  if (/^https?:\/\//i.test(value)) return value
  try { return new URL(value, new URL(CMS_API_URL).origin).toString() } catch { return value }
}

function transformCmsProduct(row: CmsProduct): Product {
  const custom = row.custom_fields || {}
  const regularPrice = Number(row.regular_price || 0)
  const salePrice = row.sale_price === null || row.sale_price === undefined ? undefined : Number(row.sale_price)
  const variants = (row.variants || []).map((variant) => ({
    id: Number(variant.id),
    size: String(variant.name),
    slug: `${row.slug}?variant=${variant.id}`,
    regularPrice: Number(variant.regular_price),
    salePrice: variant.sale_price === null || variant.sale_price === undefined ? null : Number(variant.sale_price),
    stock: Number(variant.stock),
  }))
  return {
    id: Number(row.id),
    slug: row.slug,
    title: row.name,
    description: row.description || "",
    excerpt: row.excerpt || "",
    image: cmsAssetUrl(row.image_url),
    gallery: (row.gallery || []).map((image) => ({ url: cmsAssetUrl(image.url), alt: image.alt || row.name })),
    price: regularPrice,
    salePrice,
    size_guide: cmsAssetUrl(row.size_guide_url),
    variants,
    size: typeof custom.size === "string" ? custom.size : undefined,
    material: row.material || undefined,
    isBestseller: Boolean(row.is_bestseller),
    isNewArrival: Boolean(row.is_new_arrival),
    isCombo: Boolean(row.is_combo),
    thakur_type: row.thakur_type || undefined,
    rating: row.rating === null || row.rating === undefined ? undefined : Number(row.rating),
    stock: Number(row.stock ?? 0),
    seoTitle: row.seo_title || undefined,
    seoDescription: row.seo_description || undefined,
    canonicalUrl: row.canonical_url || undefined,
    noindex: Boolean(row.noindex),
    updatedAt: row.updated_at || undefined,
    schemaJson: custom.schema_json,
    categories: row.categories || [],
  }
}

// WordPress remains a read-only compatibility source until the PHP API is configured.

/**
 * Transforms WordPress API product data into our local Product type
 */
function transformWPProduct(wp: WPProduct): Product {
  const media = wp._embedded?.["wp:featuredmedia"]?.[0]
  const terms = wp._embedded?.["wp:term"]?.[0] || []
  
  // টাইপস্ক্রিপ্ট এরর এড়াতে acf কে any হিসেবে নিয়ে ডেটা চেক করা
  const acf = wp.acf as any;

  // Size Guide ইমেজ হ্যান্ডেল করা
  let sizeGuideImg = "";
  if (acf?.size_guide) {
    sizeGuideImg = typeof acf.size_guide === 'object' 
      ? acf.size_guide?.url 
      : acf.size_guide;
  }

  return {
    id: wp.id,
    slug: wp.slug,
    title: wp.title.rendered,
    description: wp.content.rendered,
    excerpt: wp.excerpt.rendered.replace(/<[^>]+>/g, ""),
    image: media?.source_url || "",
    gallery: acf?.product_gallery?.map((img: any) => ({ url: img.url, alt: img.alt })) || [],
    
    price: Number(acf?.price || 0),
    salePrice: acf?.sale_price ? Number(acf.sale_price) : undefined,
    size: acf?.size || undefined,
    
    // সাইজ গাইড ইমেজ: এসিএফ না থাকলে ডিফল্ট ইমেজ
    size_guide: sizeGuideImg, 

    material: acf?.material || undefined,
    isBestseller: acf?.is_bestseller || false,
    isNewArrival: acf?.is_new_arrival || false,
    isCombo: acf?.is_combo || false, 
    thakur_type: acf?.thakur_type || "", 
    rating: acf?.product_rating || 0,   
    
    categories: terms.map((t: any) => ({ id: t.id, name: t.name, slug: t.slug })),
  }
}

/**
 * একই সিরিজের অন্য সাইজের প্রোডাক্টগুলো খুঁজে বের করার ফাংশন
 * এটি টাইটেলের প্রথম অংশ এবং ক্যাটাগরি একদম নিখুঁতভাবে চেক করবে
 */
export async function getProductVariants(currentProduct: Product): Promise<{size: string, slug: string}[]> {
  if (CMS_API_URL) return (currentProduct.variants || []).map(({ size, slug }) => ({ size, slug }))
  if (!WP_API_URL) return []
  try {
    // ১. টাইটেল থেকে মূল অংশ বের করা। যেমন: "Gopal Dress Red - 0" থেকে "Gopal Dress Red" নেওয়া।
    // আমরা হাইফেন (-) এর আগের অংশটুকু নেব।
    const mainTitle = currentProduct.title.split('-')[0].trim();
    
    // ২. বর্তমান প্রোডাক্টের ক্যাটাগরি আইডি নেওয়া
    const categoryIds = currentProduct.categories.map(c => c.id).join(',');
    
    // ৩. এপিআই কল - ক্যাটাগরি এবং সার্চ টার্ম সহ
    // আমরা ক্যাটাগরি লক করে দিচ্ছি যাতে অন্য ড্রেস না আসে
    const res = await fetch(
      `${WP_API_URL}/products?search=${encodeURIComponent(mainTitle)}&categories=${categoryIds}&_embed=true`
    );
    
    const data: WPProduct[] = await res.json();
    
    // ৪. কড়া ফিল্টারিং (Strict Filtering)
    const variants = data
      .filter(wp => {
        const wpTitle = wp.title.rendered.toLowerCase();
        const searchTitle = mainTitle.toLowerCase();
        
        // চেক করবে যে টাইটেলের প্রথম অংশটুকু একদম হুবহু মিলছে কি না
        // এতে "Red" ড্রেস "Yellow" এর মধ্যে ঢুকবে না
        const isExactMatch = wpTitle.startsWith(searchTitle);
        
        return wp.acf?.size && isExactMatch;
      })
      .map(wp => ({
        size: String(wp.acf.size),
        slug: wp.slug
      }));

    // ৫. একই সাইজ দুইবার থাকলে ফিল্টার করা এবং সাইজ অনুযায়ী সাজানো
    const uniqueVariants = Array.from(new Map(variants.map(v => [v.size, v])).values());
    
    return uniqueVariants.sort((a, b) => {
        const sizeA = parseFloat(a.size) || 0;
        const sizeB = parseFloat(b.size) || 0;
        return sizeA - sizeB;
    });

  } catch (error) {
    console.error("Variant fetch error:", error);
    return [];
  }
}

/**
 * Fetches products from WordPress with optional filters
 */
export async function getProducts(params?: {
  category?: string
  search?: string
  perPage?: number
  page?: number
  bestseller?: boolean
  newArrival?: boolean
  combo?: boolean
  material?: string 
  thakur?: string    
  rating?: number    
}): Promise<{ products: Product[]; total: number }> {
  if (CMS_API_URL) {
    try {
      let products = (await cmsRows<CmsProduct>("products")).map(transformCmsProduct)
      if (params?.search) {
        const term = params.search.toLowerCase()
        products = products.filter((product) => `${product.title} ${product.description} ${product.excerpt}`.toLowerCase().includes(term))
      }
      if (params?.category) products = products.filter((product) => product.categories.some((category) => category.slug === params.category))
      if (params?.bestseller) products = products.filter((product) => product.isBestseller)
      if (params?.newArrival) products = products.filter((product) => product.isNewArrival)
      if (params?.combo) products = products.filter((product) => product.isCombo)
      if (params?.material) products = products.filter((product) => product.material?.toLowerCase() === params.material?.toLowerCase())
      if (params?.thakur) products = products.filter((product) => product.thakur_type?.toLowerCase() === params.thakur?.toLowerCase())
      if (params?.rating) products = products.filter((product) => (product.rating || 0) >= (params.rating || 0))
      const total = products.length
      const perPage = Math.max(1, params?.perPage || 100)
      const page = Math.max(1, params?.page || 1)
      return { products: products.slice((page - 1) * perPage, page * perPage), total }
    } catch (error) {
      console.error("PHP CMS catalog request failed", error)
      return { products: [], total: 0 }
    }
  }
  if (!WP_API_URL) return { products: [], total: 0 }
  
  try {
    const queryParams = new URLSearchParams()
    queryParams.set("_embed", "true")
    queryParams.set("per_page", "100") 
    
    if (params?.search) queryParams.set("search", params.search)

    const res = await fetch(`${WP_API_URL}/products?${queryParams.toString()}`, {
      next: { revalidate: 60 },
    })
    
    if (!res.ok) throw new Error("Failed to fetch products")
    const data: WPProduct[] = await res.json()
    
    let products = data.map(transformWPProduct)

    if (params?.category) {
      products = products.filter((p) => 
        p.categories.some((c) => c.slug === params.category)
      )
    }

    if (params?.bestseller) products = products.filter((p) => p.isBestseller)
    if (params?.newArrival) products = products.filter((p) => p.isNewArrival)
    if (params?.combo) products = products.filter((p) => (p as any).isCombo === true)

    if (params?.material) {
        products = products.filter((p) => p.material?.toLowerCase() === params.material?.toLowerCase())
    }

    if (params?.thakur) {
        products = products.filter((p) => (p as any).thakur_type?.toLowerCase() === params.thakur?.toLowerCase())
    }

    const perPage = params?.perPage || 100
    const page = params?.page || 1
    const paginatedProducts = products.slice((page - 1) * perPage, page * perPage)

    return { products: paginatedProducts, total: products.length }
  } catch (error) {
    console.error("Fetch error:", error)
    return { products: [], total: 0 }
  }
}

export async function getProductById(id: number | string): Promise<Product | null> {
  if (!Number.isSafeInteger(Number(id)) || Number(id) < 1) return null
  if (CMS_API_URL) {
    try { return (await cmsRows<CmsProduct>("products")).map(transformCmsProduct).find((product) => product.id === Number(id)) || null }
    catch (error) { console.error("PHP CMS product request failed", error); return null }
  }
  if (!WP_API_URL) return null
  const { products } = await getProducts({ perPage: 100 })
  return products.find((product) => product.id === Number(id)) || null
}

export async function getProductBySlug(slug: string): Promise<Product | null> {
  if (CMS_API_URL) {
    try { return (await cmsRows<CmsProduct>("products")).map(transformCmsProduct).find((product) => product.slug === slug) || null }
    catch (error) { console.error("PHP CMS product request failed", error); return null }
  }
  if (!WP_API_URL) return null
  try {
    const res = await fetch(`${WP_API_URL}/products?slug=${slug}&_embed=true`, {
      next: { revalidate: 60 },
    })
    if (!res.ok) throw new Error("Failed to fetch product")
    const data: WPProduct[] = await res.json()
    if (data.length === 0) return null
    return transformWPProduct(data[0])
  } catch (error) {
    return null
  }
}

export async function getCategories(): Promise<Category[]> {
  if (CMS_API_URL) {
    try {
      const rows = await cmsRows<Record<string, unknown> & { id: number; name: string; slug: string; description?: string; image_url?: string | null; product_count?: number }>("categories")
      return rows.map((row) => ({ id: Number(row.id), name: row.name, slug: row.slug, count: Number(row.product_count || 0), description: row.description || "", image: cmsAssetUrl(row.image_url) }))
    } catch (error) { console.error("PHP CMS category request failed", error); return [] }
  }
  if (!WP_API_URL) return []
  try {
    const res = await fetch(`${WP_API_URL}/product-category?per_page=100&hide_empty=false`, {
      next: { revalidate: 300 },
    })
    if (!res.ok) throw new Error("Failed to fetch categories")
    const data: WPCategory[] = await res.json()
    return data.map((cat) => transformWPCategory(cat))
  } catch (error) {
    return [] 
  }
}

function transformWPCategory(wp: WPCategory): Category {
  let acfImage = "";
  if (wp.acf?.category_image) {
    acfImage = typeof wp.acf.category_image === "object" ? wp.acf.category_image?.url : wp.acf.category_image;
  }

  return {
    id: wp.id,
    name: wp.name,
    slug: wp.slug,
    count: wp.count,
    description: wp.description || "",
    image: acfImage,
  };
}

export type CmsPageRecord = {
  id: number
  title: string
  slug: string
  content: string
  sections: unknown
  seo_title?: string | null
  seo_description?: string | null
  canonical_url?: string | null
  og_image?: string | null
  schema_json?: unknown
  noindex?: number | boolean
  updated_at?: string
}

export type CmsPostRecord = {
  id: number
  title: string
  slug: string
  excerpt: string
  content: string
  featured_image?: string | null
  published_at?: string | null
  seo_title?: string | null
  seo_description?: string | null
  canonical_url?: string | null
  noindex?: number | boolean
  updated_at?: string
  categories?: { id: number; name: string; slug: string }[]
  tags?: { id: number; name: string; slug: string }[]
}

export type CmsContentBlock = { id: number; title: string; slug: string; content: string }

export async function getCmsContentBlocks(): Promise<CmsContentBlock[]> {
  if (!CMS_API_URL) return []
  try { return await cmsRows<CmsContentBlock>("content-blocks") }
  catch (error) { console.error("PHP CMS content blocks request failed", error); return [] }
}

export async function getCmsPages(): Promise<CmsPageRecord[]> {
  if (!CMS_API_URL) return []
  try { return await cmsRows<CmsPageRecord>("pages") }
  catch (error) { console.error("PHP CMS pages request failed", error); return [] }
}

export async function getCmsPageBySlug(slug: string): Promise<CmsPageRecord | null> {
  return (await getCmsPages()).find((page) => page.slug === slug) || null
}

export async function getCmsPosts(): Promise<CmsPostRecord[]> {
  if (!CMS_API_URL) return []
  try { return await cmsRows<CmsPostRecord>("posts") }
  catch (error) { console.error("PHP CMS posts request failed", error); return [] }
}

export async function getCmsPostBySlug(slug: string): Promise<CmsPostRecord | null> {
  return (await getCmsPosts()).find((post) => post.slug === slug) || null
}
