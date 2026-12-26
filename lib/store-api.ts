import type { Category, Product } from "./types"

const apiBaseUrl = process.env.NEXT_PUBLIC_API_BASE_URL?.replace(/\/$/, "")

async function request<T>(path: string): Promise<T | null> {
  if (!apiBaseUrl) return null
  try {
    const response = await fetch(`${apiBaseUrl}${path}`, { next: { revalidate: 60 } })
    if (!response.ok) return null
    return (await response.json()) as T
  } catch {
    return null
  }
}

function mapProduct(record: Record<string, unknown>): Product {
  return {
    id: Number(record.id),
    slug: String(record.slug ?? ""),
    title: String(record.title ?? record.name ?? ""),
    description: String(record.description ?? ""),
    excerpt: String(record.excerpt ?? ""),
    image: String(record.image ?? "/images/brand.webp"),
    gallery: Array.isArray(record.gallery) ? record.gallery as Product["gallery"] : [],
    price: Number(record.price ?? 0),
    salePrice: record.salePrice == null ? undefined : Number(record.salePrice),
    size: record.size == null ? undefined : String(record.size),
    size_guide: record.size_guide == null ? undefined : String(record.size_guide),
    material: record.material == null ? undefined : String(record.material),
    isBestseller: Boolean(record.isBestseller),
    isNewArrival: Boolean(record.isNewArrival),
    isCombo: Boolean(record.isCombo),
    thakur_type: record.thakur_type == null ? undefined : String(record.thakur_type),
    rating: record.rating == null ? undefined : Number(record.rating),
    categories: Array.isArray(record.categories) ? record.categories as Product["categories"] : [],
  }
}

function mapCategory(record: Record<string, unknown>): Category {
  return {
    id: Number(record.id),
    name: String(record.name ?? ""),
    slug: String(record.slug ?? ""),
    count: Number(record.count ?? 0),
    description: String(record.description ?? ""),
    image: String(record.image ?? "/images/categories/dresses.jpg"),
  }
}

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
  const query = new URLSearchParams()
  if (params?.category) query.set("category", params.category)
  if (params?.search) query.set("search", params.search)
  if (params?.material) query.set("material", params.material)
  if (params?.bestseller) query.set("bestseller", "true")
  if (params?.newArrival) query.set("new", "true")
  if (params?.combo) query.set("combo", "true")
  if (params?.perPage) query.set("perPage", String(params.perPage))
  if (params?.page) query.set("page", String(params.page))
  const suffix = query.size ? `?${query.toString()}` : ""
  const result = await request<{ products?: Record<string, unknown>[]; total?: number }>(`/products${suffix}`)
  const products = (result?.products ?? []).map(mapProduct)
  return { products, total: Number(result?.total ?? products.length) }
}

export async function getProductBySlug(slug: string): Promise<Product | null> {
  const result = await request<{ product?: Record<string, unknown> }>(`/products/${encodeURIComponent(slug)}`)
  return result?.product ? mapProduct(result.product) : null
}

export async function getProductVariants(product: Product): Promise<{ size: string; slug: string }[]> {
  const result = await request<{ variants?: { size: string; slug: string }[] }>(`/products/${encodeURIComponent(product.slug)}/variants`)
  return result?.variants ?? []
}

export async function getCategories(): Promise<Category[]> {
  const result = await request<{ categories?: Record<string, unknown>[] }>("/categories")
  return (result?.categories ?? []).map(mapCategory)
}

export function getWhatsAppLink(product: Product): string {
  const message = encodeURIComponent(`Namaskar! I am interested in ordering "${product.title}".\n\nPrice: Rs ${product.salePrice || product.price}\nSize: ${product.size || "N/A"}\n\nPlease share more details.`)
  const whatsapp = process.env.NEXT_PUBLIC_STORE_WHATSAPP || "918637824619"
  return `https://wa.me/${whatsapp}?text=${message}`
}
