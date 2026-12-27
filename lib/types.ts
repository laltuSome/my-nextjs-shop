export interface Product {
  id: number
  slug: string
  title: string
  description: string
  excerpt: string
  image: string
  gallery: { url: string; alt: string }[]
  price: number
  salePrice?: number
  stock?: number
  color?: string
  size_guide?: string
  variants?: { size: string; slug: string }[]
  size?: string
  material?: string
  variations?: ProductVariation[]
  isBestseller: boolean
  isNewArrival: boolean
  isCombo: boolean
  thakur_type?: string
  rating?: number
  reviewCount?: number
  ratingBreakdown?: { stars: number; count: number }[]
  reviews?: ProductReview[]
  seoTitle?: string | null
  metaDescription?: string | null
  canonicalUrl?: string | null
  noindex?: boolean | number
  categories: { id: number; name: string; slug: string }[]
}

export interface ProductReview {
  id: number
  reviewerName: string
  title: string
  body: string
  rating: number
  reviewDate: string
}

export interface ProductVariation {
  id: number
  sku: string | null
  color: string | null
  material: string | null
  size: string | null
  price: number
  salePrice: number | null
  stock: number
  image: string | null
}

export interface Category {
  id: number
  name: string
  slug: string
  count: number
  description: string
  image: string
  bannerImage?: string | null
}
