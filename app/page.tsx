import { HeroSection } from "@/components/hero-section"
import { CategoryGrid } from "@/components/category-grid"
import { ProductSection } from "@/components/product-section"
import { WhatsAppCTA } from "@/components/whatsapp-cta"
import { ReviewVideoSection } from "@/components/ReviewVideoSection"
import { PujaFardoCTA } from "@/components/PujaFardoCTA"
import { WhatsAppFloat } from "@/components/whatsapp-float"
import { getProducts, getCategories } from "@/lib/wordpress"
import { ComboSection } from "@/components/ComboSection"
import type { Metadata } from "next"
import { getStoreSettings } from "@/lib/store-settings"

export async function generateMetadata(): Promise<Metadata> {
  const settings = await getStoreSettings()
  const canonical = new URL("/", settings.websiteUrl)
  return { title: settings.seoTitle, description: settings.seoDescription, alternates: { canonical }, openGraph: { url: canonical, title: settings.seoTitle, description: settings.seoDescription, siteName: settings.websiteName } }
}

export default async function HomePage() {
  // Fetching data from WordPress API in parallel
  const [
    categories, 
    { products: bestsellers }, 
    { products: newArrivals },
    { products: combos },
    { products: catalog }
  ] = await Promise.all([
    getCategories(),
    getProducts({ bestseller: true }),
    getProducts({ newArrival: true }),
    getProducts({ combo: true, perPage: 3 }),
    getProducts({ perPage: 100 }),
  ])
  const prices = catalog.map((product) => Number(product.salePrice ?? product.price)).filter((price) => Number.isFinite(price) && price > 0)
  const startingPrice = prices.length ? Math.min(...prices) : null

  return (
    <>
      <HeroSection startingPrice={startingPrice} />
      
      <CategoryGrid categories={categories} />

    <ComboSection products={combos} />

      {/* Bestsellers Section */}
      <ProductSection
        title="Bestsellers"
        subtitle="Most loved by our devotees"
        products={bestsellers}
        viewAllHref="/products?bestseller=true"
      />

      <div className="mx-auto max-w-7xl px-4">
        <hr className="border-border" />
      </div>

      {/* New Arrivals Section */}
      <ProductSection
        title="New Arrivals"
        subtitle="Fresh additions to our collection"
        products={newArrivals}
        viewAllHref="/products?new=true"
      />
 <WhatsAppCTA />
      <ReviewVideoSection />
      
      <PujaFardoCTA />
      
     
      
      <WhatsAppFloat />
    </>
  )
}
