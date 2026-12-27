import type { Product } from "@/lib/types"

export interface ProductFilterValues {
  q?: string
  material?: string
  thakur?: string
  price?: string
  rating?: string
}

export function filterProducts(products: Product[], filters: ProductFilterValues): Product[] {
  const search = filters.q?.trim().toLowerCase()
  const material = filters.material?.trim().toLowerCase()
  const thakur = filters.thakur?.trim().toLowerCase()
  const price = filters.price ? Number(filters.price) : null
  const rating = filters.rating ? Number(filters.rating) : null

  return products.filter((product) => {
    const actualPrice = product.salePrice || product.price
    const searchable = `${product.title} ${product.description} ${product.excerpt}`.toLowerCase()
    if (search && !searchable.includes(search)) return false
    if (material && product.material?.trim().toLowerCase() !== material) return false
    if (thakur && product.thakur_type?.trim().toLowerCase() !== thakur) return false
    if (price !== null && Number.isFinite(price) && actualPrice !== price) return false
    if (rating !== null && Number.isFinite(rating) && (product.rating ?? 0) < rating) return false
    return true
  })
}
