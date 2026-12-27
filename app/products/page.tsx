import type { Metadata } from "next"
import Link from "next/link"
import { getProducts } from "@/lib/store-api"
import { filterProducts } from "@/lib/product-filtering"
import { ProductCard } from "@/components/product-card"
import { WhatsAppFloat } from "@/components/whatsapp-float"
import { ProductFilters } from "@/components/ProductFilters"

export const metadata: Metadata = {
  title: "All Products",
  description: "Browse our complete collection of Laddu Gopal dresses.",
}

interface PageProps {
  searchParams: Promise<{
    q?: string
    material?: string
    thakur?: string
    price?: string
    rating?: string
    bestseller?: string
    new?: string
  }>
}

export default async function ProductsPage({ searchParams }: PageProps) {
  const params = await searchParams
  const { products } = await getProducts({
    bestseller: params.bestseller === "true" || undefined,
    newArrival: params.new === "true" || undefined,
    search: params.q || undefined,
    perPage: 100,
  })
  const filteredProducts = filterProducts(products, params)
  const title = params.bestseller === "true" ? "Bestsellers" : params.new === "true" ? "New Arrivals" : "All Products"

  return (
    <>
      <section className="mx-auto max-w-7xl px-4 py-6 md:py-10">
        <header className="mb-6 rounded-3xl bg-gradient-to-r from-[#fff8e7] to-[#f8e9eb] p-5 sm:p-7">
          <nav className="mb-3 flex items-center gap-2 text-sm font-medium text-muted-foreground" aria-label="Breadcrumb">
            <Link href="/" className="hover:text-[#772237]">Home</Link>
            <span aria-hidden="true">/</span>
            <span className="font-bold text-[#772237]">{title}</span>
          </nav>
          <h1 className="font-serif text-3xl font-black uppercase leading-tight text-[#772237] md:text-5xl">
            {title}
          </h1>
          <p className="mt-2 text-sm text-gray-600 md:text-base">Handcrafted with love for your deities.</p>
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
              <div className="rounded-3xl border border-dashed border-gray-300 bg-gray-50 py-16 text-center">
                <p className="text-lg font-medium text-gray-500">No products match your filters.</p>
                <Link href="/products" className="mt-4 inline-block font-bold text-[#772237] underline">
                  Reset filters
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
