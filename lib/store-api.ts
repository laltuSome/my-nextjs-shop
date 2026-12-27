import type { Category, Product, ProductReview, ProductVariation } from "./types"

const apiBaseUrl = process.env.NEXT_PUBLIC_API_BASE_URL?.replace(/\/$/, "")

async function request<T>(path: string, revalidate = 60): Promise<T | null> {
  if (!apiBaseUrl) return null
  try {
    const response = await fetch(`${apiBaseUrl}${path}`, { next: { revalidate } })
    if (!response.ok) return null
    return (await response.json()) as T
  } catch {
    return null
  }
}

function mapProduct(record: Record<string, unknown>): Product {
  const image = String(record.image ?? "")
  const variations = Array.isArray(record.variations)
    ? record.variations.flatMap((variation) => {
        const mapped = mapProductVariation(variation)
        return mapped ? [mapped] : []
      })
    : []
  return {
    id: Number(record.id),
    slug: String(record.slug ?? ""),
    title: String(record.title ?? record.name ?? ""),
    description: String(record.description ?? ""),
    excerpt: String(record.excerpt ?? ""),
    image: image === "" || image === "/images/brand.webp" ? "/brand.webp" : image,
    gallery: Array.isArray(record.gallery) ? record.gallery as Product["gallery"] : [],
    price: Number(record.price ?? 0),
    salePrice: record.salePrice == null ? undefined : Number(record.salePrice),
    stock: record.stock == null ? undefined : Number(record.stock),
    color: record.color == null ? undefined : String(record.color),
    size: record.size == null ? undefined : String(record.size),
    size_guide: record.size_guide == null ? undefined : String(record.size_guide),
    material: record.material == null ? undefined : String(record.material),
    variations,
    isBestseller: Boolean(record.isBestseller),
    isNewArrival: Boolean(record.isNewArrival),
    isCombo: Boolean(record.isCombo),
    thakur_type: record.thakur_type == null ? undefined : String(record.thakur_type),
    rating: Number.isFinite(Number(record.rating)) && record.rating != null ? Number(record.rating) : undefined,
    reviewCount: Number.isSafeInteger(Number(record.reviewCount)) && Number(record.reviewCount) >= 0 ? Number(record.reviewCount) : 0,
    ratingBreakdown: mapRatingBreakdown(record.ratingBreakdown),
    reviews: Array.isArray(record.reviews) ? record.reviews.flatMap((review) => {
      const mapped = mapProductReview(review)
      return mapped ? [mapped] : []
    }) : undefined,
    seoTitle: record.seo_title == null ? null : String(record.seo_title),
    metaDescription: record.meta_description == null ? null : String(record.meta_description),
    canonicalUrl: record.canonical_url == null ? null : String(record.canonical_url),
    noindex: record.noindex == null ? false : Boolean(record.noindex),
    categories: Array.isArray(record.categories) ? record.categories as Product["categories"] : [],
  }
}

function mapProductReview(value: unknown): ProductReview | null {
  if (!value || typeof value !== "object" || Array.isArray(value)) return null
  const record = value as Record<string, unknown>
  const id = Number(record.id)
  const rating = Number(record.rating)
  if (!Number.isSafeInteger(id) || id < 1 || !Number.isInteger(rating) || rating < 1 || rating > 5) return null
  return {
    id,
    reviewerName: String(record.reviewerName ?? ""),
    title: String(record.title ?? ""),
    body: String(record.body ?? ""),
    rating,
    reviewDate: String(record.reviewDate ?? ""),
  }
}

function mapRatingBreakdown(value: unknown): Product["ratingBreakdown"] {
  if (!Array.isArray(value)) return undefined
  return value.flatMap((entry) => {
    if (!entry || typeof entry !== "object" || Array.isArray(entry)) return []
    const record = entry as Record<string, unknown>
    const stars = Number(record.stars)
    const count = Number(record.count)
    if (!Number.isInteger(stars) || stars < 1 || stars > 5 || !Number.isSafeInteger(count) || count < 0) return []
    return [{ stars, count }]
  })
}

function mapProductVariation(value: unknown): ProductVariation | null {
  if (!value || typeof value !== "object" || Array.isArray(value)) return null
  const record = value as Record<string, unknown>
  const id = Number(record.id)
  const price = Number(record.price)
  const stock = Number(record.stock)
  if (!Number.isSafeInteger(id) || id < 1 || !Number.isFinite(price) || price < 0 || !Number.isSafeInteger(stock) || stock < 0) return null
  return {
    id,
    sku: record.sku == null ? null : String(record.sku),
    color: record.color == null ? null : String(record.color),
    material: record.material == null ? null : String(record.material),
    size: record.size == null ? null : String(record.size),
    price,
    salePrice: record.salePrice == null ? null : Number(record.salePrice),
    stock,
    image: record.image == null ? null : String(record.image),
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
    bannerImage: record.bannerImage == null ? null : String(record.bannerImage),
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
  const result = await request<{ products?: Record<string, unknown>[]; total?: number }>(`/products${suffix}`, 0)
  const products = (result?.products ?? []).map(mapProduct)
  return { products, total: Number(result?.total ?? products.length) }
}

export async function getProductBySlug(slug: string): Promise<Product | null> {
  const result = await request<{ product?: Record<string, unknown> }>(`/products/${encodeURIComponent(slug)}`, 0)
  return result?.product ? mapProduct(result.product) : null
}

export async function getProductVariants(product: Product): Promise<{ size: string; slug: string }[]> {
  const result = await request<{ variants?: { size: string; slug: string }[] }>(`/products/${encodeURIComponent(product.slug)}/variants`)
  return result?.variants ?? []
}

export interface ProductPaymentSettings {
  bookingEnabled: boolean
  bookingAmount: number
  fullPaymentEnabled: boolean
  qrImage: string
}

export async function getProductPaymentSettings(): Promise<ProductPaymentSettings> {
  const defaults: ProductPaymentSettings = {
    bookingEnabled: true,
    bookingAmount: 1,
    fullPaymentEnabled: false,
    qrImage: "",
  }
  const result = await request<{ settings?: Record<string, unknown> }>("/product-payments/settings", 0)
  const raw = result?.settings
  if (!raw || typeof raw !== "object" || Array.isArray(raw)) return defaults
  const qrImage = typeof raw.qrImage === "string" && safeHomepageMediaUrl(raw.qrImage) ? raw.qrImage : ""
  const bookingAmount = Number(raw.bookingAmount)
  return {
    bookingEnabled: raw.bookingEnabled === true,
    bookingAmount: Number.isFinite(bookingAmount) && bookingAmount > 0 ? bookingAmount : defaults.bookingAmount,
    fullPaymentEnabled: raw.fullPaymentEnabled === true,
    qrImage,
  }
}

export async function getCategories(): Promise<Category[]> {
  const result = await request<{ categories?: Record<string, unknown>[] }>("/categories", 0)
  return (result?.categories ?? []).map(mapCategory)
}

export interface HomepageSettings {
  heroHeading: string
  heroSubheading: string
  heroNames: string
  heroDescription: string
  heroStartingPrice: string
  heroSlide1: string
  heroSlide2: string
  heroSlide3: string
  categoriesTitle: string
  categoriesSubtitle: string
  comboTitle: string
  comboSubtitle: string
  bestsellersTitle: string
  bestsellersSubtitle: string
  newArrivalsTitle: string
  newArrivalsSubtitle: string
  ourStoreTitle: string
  ourStoreDescription: string
  ourStoreSlides: HomepageStoreSlide[]
  whatsappTitle: string
  whatsappDescription: string
  whatsappButton: string
  seoTitle: string
  metaDescription: string
  showCategories: boolean
  showCombos: boolean
  showBestsellers: boolean
  showNewArrivals: boolean
  showOurStore: boolean
  showWhatsApp: boolean
  showReviews: boolean
  showPujaFardo: boolean
}

export interface HomepageStoreSlide {
  type: "image" | "video"
  src: string
  caption: string
  alt: string
}

type HomepageFlagKey =
  | "showCategories"
  | "showCombos"
  | "showBestsellers"
  | "showNewArrivals"
  | "showOurStore"
  | "showWhatsApp"
  | "showReviews"
  | "showPujaFardo"

type HomepageTextKey = Exclude<keyof HomepageSettings, HomepageFlagKey | "ourStoreSlides">

const defaultHomepageSettings: HomepageSettings = {
  heroHeading: "Beautiful Dresses",
  heroSubheading: "for Your",
  heroNames: "Laddu Gopal, Radha Rani, Kanha Ji, Gopal Ji",
  heroDescription: "Explore our diverse range of Sarees, Ghagras, Jewelry, Mukuts, and Singhasans for every deity. We offer both online and offline shopping experiences. Visit our physical store or contact us directly for assistance.",
  heroStartingPrice: "50",
  heroSlide1: "/images/banner1.jpg",
  heroSlide2: "/images/banner2.jpg",
  heroSlide3: "/images/banner3.jpg",
  categoriesTitle: "Shop by Category",
  categoriesSubtitle: "Find the perfect outfit for every occasion",
  comboTitle: "Gopal Ji Special Combos",
  comboSubtitle: "Full Shringar Set: Dress, Jewelry, Pagri & More",
  bestsellersTitle: "Bestsellers",
  bestsellersSubtitle: "Most loved by our devotees",
  newArrivalsTitle: "New Arrivals",
  newArrivalsSubtitle: "Fresh additions to our collection",
  ourStoreTitle: "A Little Look at Our Store",
  ourStoreDescription: "Explore a few sample views from our collection. Replace these demo visuals with photos or videos from your real shop so customers can see the store behind their orders.",
  ourStoreSlides: [
    {
      type: "image",
      src: "/images/image%20(8).jpg",
      caption: "Demo product display · replace with your real shop photo",
      alt: "Sample pink devotional outfit and jewelry display",
    },
    {
      type: "image",
      src: "/images/image%20(9).jpg",
      caption: "Demo product display · replace with your real shop photo",
      alt: "Sample devotional outfit display",
    },
    {
      type: "image",
      src: "/images/image%20(10).jpg",
      caption: "Demo product display · replace with your real shop photo",
      alt: "Sample green devotional outfit display",
    },
  ],
  whatsappTitle: "Order via WhatsApp",
  whatsappDescription: "আপনার পছন্দের ডিজাইনটি খুঁজে পাচ্ছেন না? সরাসরি হোয়াটসঅ্যাপে মেসেজ দিন, আমরা সাহায্য করব।",
  whatsappButton: "Start Chatting",
  seoTitle: "",
  metaDescription: "",
  showCategories: true,
  showCombos: true,
  showBestsellers: true,
  showNewArrivals: true,
  showOurStore: true,
  showWhatsApp: true,
  showReviews: true,
  showPujaFardo: true,
}

function safeHomepageMediaUrl(value: string): boolean {
  const safePath = value.startsWith("/") && !value.startsWith("//") && !value.includes("\\") && !/[\u0000-\u0020]/.test(value)
  const safeExternal = /^https:\/\/[^\s]+$/i.test(value) || /^http:\/\/(?:localhost|127\.0\.0\.1|\[::1\])(?::\d+)?(?:\/|$)/i.test(value)
  return safePath || safeExternal
}

function mapHomepageStoreSlides(value: unknown): HomepageStoreSlide[] {
  if (!Array.isArray(value)) return defaultHomepageSettings.ourStoreSlides
  return value.slice(0, 5).flatMap((entry): HomepageStoreSlide[] => {
    if (!entry || typeof entry !== "object" || Array.isArray(entry)) return []
    const slide = entry as Record<string, unknown>
    const type = slide.type
    const src = typeof slide.src === "string" ? slide.src : ""
    if ((type !== "image" && type !== "video") || !safeHomepageMediaUrl(src)) return []
    if (type === "video" && !/\.(?:mp4|webm)(?:[?#]|$)/i.test(src)) return []
    if (type === "image" && /\.(?:mp4|webm)(?:[?#]|$)/i.test(src)) return []
    return [{
      type,
      src,
      caption: typeof slide.caption === "string" ? slide.caption.slice(0, 200) : "",
      alt: typeof slide.alt === "string" ? slide.alt.slice(0, 255) : "",
    }]
  })
}

export async function getHomepageSettings(): Promise<HomepageSettings> {
  const result = await request<{ settings?: Record<string, unknown> }>("/settings/public", 0)
  const raw = result?.settings?.homepage
  if (!raw || typeof raw !== "object" || Array.isArray(raw)) return defaultHomepageSettings
  const saved = raw as Record<string, unknown>
  const text = (key: HomepageTextKey): string => typeof saved[key] === "string" ? saved[key] : defaultHomepageSettings[key]
  const image = (key: "heroSlide1" | "heroSlide2" | "heroSlide3") => {
    const value = text(key)
    return safeHomepageMediaUrl(value) ? value : defaultHomepageSettings[key]
  }
  const flag = (key: HomepageFlagKey): boolean => typeof saved[key] === "boolean" ? saved[key] : defaultHomepageSettings[key]
  return {
    ...defaultHomepageSettings,
    heroHeading: text("heroHeading"),
    heroSubheading: text("heroSubheading"),
    heroNames: text("heroNames"),
    heroDescription: text("heroDescription"),
    heroStartingPrice: text("heroStartingPrice"),
    heroSlide1: image("heroSlide1"),
    heroSlide2: image("heroSlide2"),
    heroSlide3: image("heroSlide3"),
    categoriesTitle: text("categoriesTitle"),
    categoriesSubtitle: text("categoriesSubtitle"),
    comboTitle: text("comboTitle"),
    comboSubtitle: text("comboSubtitle"),
    bestsellersTitle: text("bestsellersTitle"),
    bestsellersSubtitle: text("bestsellersSubtitle"),
    newArrivalsTitle: text("newArrivalsTitle"),
    newArrivalsSubtitle: text("newArrivalsSubtitle"),
    ourStoreTitle: text("ourStoreTitle"),
    ourStoreDescription: text("ourStoreDescription"),
    ourStoreSlides: mapHomepageStoreSlides(saved.ourStoreSlides),
    whatsappTitle: text("whatsappTitle"),
    whatsappDescription: text("whatsappDescription"),
    whatsappButton: text("whatsappButton"),
    seoTitle: text("seoTitle"),
    metaDescription: text("metaDescription"),
    showCategories: flag("showCategories"),
    showCombos: flag("showCombos"),
    showBestsellers: flag("showBestsellers"),
    showNewArrivals: flag("showNewArrivals"),
    showOurStore: flag("showOurStore"),
    showWhatsApp: flag("showWhatsApp"),
    showReviews: flag("showReviews"),
    showPujaFardo: flag("showPujaFardo"),
  }
}

export interface NavigationItem {
  id: number
  label: string
  url: string
  sortOrder: number
  children: NavigationItem[]
}

interface RawNavigationItem extends NavigationItem {
  parentId: number | null
}

export async function getNavigationMenu(): Promise<NavigationItem[] | null> {
  const result = await request<{ items?: Record<string, unknown>[] }>("/menus?location=header", 0)
  if (!result) return null
  const items: RawNavigationItem[] = []
  for (const record of result.items ?? []) {
    const url = String(record.url ?? "")
    const safePath = url.startsWith("/") && !url.startsWith("//") && !url.includes("\\") && !/[\u0000-\u0020]/.test(url)
    const safeExternal = /^https:\/\/[^\s]+$/i.test(url) || /^http:\/\/(?:localhost|127\.0\.0\.1|\[::1\])(?::\d+)?(?:\/|$)/i.test(url)
    if (!safePath && !safeExternal) continue
    const id = Number(record.id)
    const label = String(record.label ?? "")
    if (!Number.isSafeInteger(id) || id < 1 || label === "") continue
    items.push({
      id,
      label,
      url,
      sortOrder: Number(record.sortOrder ?? 0),
      parentId: record.parentId == null ? null : Number(record.parentId),
      children: [],
    })
  }
  items.sort((left, right) => left.sortOrder - right.sortOrder)

  const itemById = new Map(items.map((item) => [item.id, item]))
  const roots = items.filter((item) => item.parentId === null || item.parentId === item.id || !itemById.has(item.parentId))
  const rootIds = new Set(roots.map((item) => item.id))
  const orphans: typeof items = []
  items.forEach((item) => {
    if (item.parentId === null || rootIds.has(item.id)) return
    const parent = itemById.get(item.parentId)
    if (parent && rootIds.has(parent.id) && parent.id !== item.id) parent.children.push(item)
    else orphans.push(item)
  })

  return [...roots, ...orphans].sort((left, right) => left.sortOrder - right.sortOrder)
    .map((item) => ({
      id: item.id,
      label: item.label,
      url: item.url,
      sortOrder: item.sortOrder,
      children: item.children.sort((left, right) => left.sortOrder - right.sortOrder)
        .map((child) => ({
          id: child.id,
          label: child.label,
          url: child.url,
          sortOrder: child.sortOrder,
          children: [],
        })),
    }))
}

export interface AppearanceSettings {
  primary?: string
  accent?: string
  background?: string
  foreground?: string
}

export async function getAppearanceSettings(): Promise<AppearanceSettings | null> {
  const result = await request<{ settings?: Record<string, unknown> }>("/settings/public")
  const raw = result?.settings?.appearance
  if (!raw || typeof raw !== "object" || Array.isArray(raw)) return null
  const appearance = raw as Record<string, unknown>
  const color = (key: keyof AppearanceSettings) => {
    const value = appearance[key]
    return typeof value === "string" && /^#[\da-f]{6}$/i.test(value) ? value : undefined
  }
  return {
    primary: color("primary"),
    accent: color("accent"),
    background: color("background"),
    foreground: color("foreground"),
  }
}

export interface OfferPopupSettings {
  enabled: boolean
  title: string
  description: string
  imageUrl: string
  imageAlt: string
  buttonLabel: string
  buttonUrl: string
}

const defaultOfferPopupSettings: OfferPopupSettings = {
  enabled: false,
  title: "",
  description: "",
  imageUrl: "",
  imageAlt: "",
  buttonLabel: "",
  buttonUrl: "",
}

export async function getOfferPopupSettings(): Promise<OfferPopupSettings> {
  const result = await request<{ settings?: Record<string, unknown> }>("/settings/public", 0)
  const raw = result?.settings?.offer_popup
  if (!raw || typeof raw !== "object" || Array.isArray(raw)) return defaultOfferPopupSettings

  const saved = raw as Record<string, unknown>
  const text = (key: keyof Omit<OfferPopupSettings, "enabled">): string => {
    const value = saved[key]
    return typeof value === "string" ? value : ""
  }
  const imageUrl = text("imageUrl")
  const buttonUrl = text("buttonUrl")
  return {
    enabled: saved.enabled === true,
    title: text("title"),
    description: text("description"),
    imageUrl: safeHomepageMediaUrl(imageUrl) ? imageUrl : "",
    imageAlt: text("imageAlt"),
    buttonLabel: text("buttonLabel"),
    buttonUrl: safeHomepageMediaUrl(buttonUrl) ? buttonUrl : "",
  }
}

export function getWhatsAppLink(product: Product): string {
  const message = encodeURIComponent(`Namaskar! I am interested in ordering "${product.title}".\n\nPrice: Rs ${product.salePrice || product.price}\nSize: ${product.size || "N/A"}\n\nPlease share more details.`)
  const whatsapp = process.env.NEXT_PUBLIC_STORE_WHATSAPP || "918637824619"
  return `https://wa.me/${whatsapp}?text=${message}`
}
