import type { Metadata } from "next"
import Image from "next/image"
import Link from "next/link"
import { getProducts, getCategories } from "@/lib/store-api"
import { filterProducts } from "@/lib/product-filtering"
import { ProductCard } from "@/components/product-card"
import { ProductFilters } from "@/components/ProductFilters"
import { WhatsAppFloat } from "@/components/whatsapp-float"
import { shouldUnoptimizeImage } from "@/lib/image-utils"

interface Props {
  params: Promise<{ slug: string }>
  searchParams: Promise<{
    q?: string
    material?: string
    thakur?: string
    price?: string
    rating?: string
  }>
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params
  const categories = await getCategories()
  const cat = categories.find((c) => c.slug === slug)
  return {
    title: cat ? cat.name : "Category",
    description: cat?.description || `Browse products in ${slug} category`,
  }
}

export default async function CategoryPage({ params, searchParams }: Props) {
  const { slug } = await params
  const filters = await searchParams
  const [categories, { products, total }] = await Promise.all([
    getCategories(),
    getProducts({ category: slug, search: filters.q || undefined, perPage: 100 }),
  ])
  const filteredProducts = filterProducts(products, filters)
  const category = categories.find((c) => c.slug === slug)
  const categoryName = category?.name || slug.charAt(0).toUpperCase() + slug.slice(1)
  const bannerImage = category?.bannerImage || category?.image || "/images/categories/dresses.jpg"
  const hasActiveFilters = Object.values(filters).some(Boolean)
  const visibleCount = hasActiveFilters ? filteredProducts.length : total

  return (
    <>
      <section className="mx-auto max-w-7xl px-4 py-8">
        <header className="mb-10 grid overflow-hidden rounded-3xl bg-[#fff8e7] shadow-sm md:grid-cols-[minmax(0,1.05fr)_minmax(0,0.95fr)]">
          <div className="flex flex-col justify-center p-6 sm:p-8 lg:p-12">
            <nav className="mb-5 flex items-center gap-2 text-sm font-medium text-muted-foreground" aria-label="Breadcrumb">
              <Link href="/" className="hover:text-[#772237]">Home</Link>
              <span aria-hidden="true">/</span>
              <span className="font-bold text-[#772237]">{categoryName}</span>
            </nav>
            <h1 className="font-serif text-4xl font-black uppercase tracking-tight text-foreground md:text-5xl">
              {categoryName}
            </h1>
            <p className="mt-3 text-sm font-bold text-[#ed701d]">
              {visibleCount} {visibleCount === 1 ? "Product" : "Products"} Found
            </p>
            {category?.description && (
              <p className="mt-4 max-w-xl text-base leading-7 text-muted-foreground sm:text-lg">
                {category.description}
              </p>
            )}
          </div>
          <div className="relative min-h-[150px] sm:min-h-[240px] md:min-h-[360px]">
            <Image
              src={bannerImage}
              alt={`${categoryName} collection banner`}
              fill
              sizes="(max-width: 768px) 100vw, 50vw"
              priority
              unoptimized={shouldUnoptimizeImage(bannerImage)}
              className="object-cover"
            />
          </div>
        </header>

        <div className="grid items-start gap-5 md:grid-cols-[15rem_minmax(0,1fr)] md:gap-8">
          <aside className="self-start md:sticky md:top-24">
            <ProductFilters products={products} />
          </aside>
          <div className="min-w-0">
            <p className="mb-4 text-xs font-bold uppercase tracking-widest text-gray-500">
              Showing {filteredProducts.length} {filteredProducts.length === 1 ? "product" : "products"}
            </p>
            {filteredProducts.length > 0 ? (
              <div className="grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-3">
                {filteredProducts.map((product) => (
                  <ProductCard key={product.id} product={product} />
                ))}
              </div>
            ) : (
              <div className="flex flex-col items-center gap-4 rounded-3xl bg-gray-50 py-16 text-center">
                <p className="text-lg text-muted-foreground">No products match your filters.</p>
                <Link href={`/category/${slug}`} className="font-bold text-[#772237] underline">
                  Clear filters
                </Link>
              </div>
            )}
          </div>
        </div>
      </section>
      
      <WhatsAppFloat />
    </>
  )
}
