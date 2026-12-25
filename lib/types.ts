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
  size_guide?: string
  variants?: { size: string; slug: string }[]
  size?: string
  material?: string
  isBestseller: boolean
  isNewArrival: boolean
  isCombo: boolean
  thakur_type?: string
  rating?: number
  categories: { id: number; name: string; slug: string }[]
}

export interface Category {
  id: number
  name: string
  slug: string
  count: number
  description: string
  image: string
}
