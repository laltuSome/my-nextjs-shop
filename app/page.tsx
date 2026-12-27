import type { Metadata } from "next"
import { HeroSection } from "@/components/hero-section"
import { CategoryGrid } from "@/components/category-grid"
import { ProductSection } from "@/components/product-section"
import { WhatsAppCTA } from "@/components/whatsapp-cta"
import { ReviewVideoSection } from "@/components/ReviewVideoSection"
import { PujaFardoCTA } from "@/components/PujaFardoCTA"
import { WhatsAppFloat } from "@/components/whatsapp-float"
import { getProducts, getCategories, getHomepageSettings } from "@/lib/store-api"
import { ComboSection } from "@/components/ComboSection"
import { OurStoreSection } from "@/components/our-store-section"
import { getCmsPage } from "@/lib/cms-api"
import { CmsPageRenderer } from "@/components/cms-page-renderer"

export async function generateMetadata(): Promise<Metadata> {
  const page = await getCmsPage("home")
  if (page) {
    return {
      title: page.seoTitle || page.title,
      description: page.metaDescription || undefined,
      alternates: page.canonicalUrl ? { canonical: page.canonicalUrl } : undefined,
      robots: page.noindex ? { index: false, follow: false } : undefined,
    }
  }
  const homepage = await getHomepageSettings()
  return {
    title: homepage.seoTitle || undefined,
    description: homepage.metaDescription || undefined,
  }
}

export default async function HomePage() {
  const cmsHome = await getCmsPage("home")
  if (cmsHome) return <CmsPageRenderer page={cmsHome} />

  // Fetching data from WordPress API in parallel
  const [
    categories,
    { products: bestsellers }, 
    { products: newArrivals },
    { products: combos },
    homepage,
  ] = await Promise.all([
    getCategories(),
    getProducts({ bestseller: true }),
    getProducts({ newArrival: true }),
    getProducts({ combo: true, perPage: 3 }),
    getHomepageSettings(),
  ])

  return (
    <>
      <HeroSection settings={homepage} />
      
      {homepage.showCategories && (
        <CategoryGrid categories={categories} title={homepage.categoriesTitle} subtitle={homepage.categoriesSubtitle} />
      )}

      {homepage.showCombos && (
        <ComboSection products={combos} title={homepage.comboTitle} subtitle={homepage.comboSubtitle} />
      )}

      {homepage.showBestsellers && (
        <ProductSection
          title={homepage.bestsellersTitle}
          subtitle={homepage.bestsellersSubtitle}
          products={bestsellers}
          viewAllHref="/products?bestseller=true"
        />
      )}

      {homepage.showBestsellers && homepage.showNewArrivals && (
        <div className="mx-auto max-w-7xl px-4">
          <hr className="border-border" />
        </div>
      )}

      {/* New Arrivals Section */}
      {homepage.showNewArrivals && (
        <ProductSection
          title={homepage.newArrivalsTitle}
          subtitle={homepage.newArrivalsSubtitle}
          products={newArrivals}
          viewAllHref="/products?new=true"
        />
      )}
      {homepage.showOurStore && (
        <OurStoreSection
          title={homepage.ourStoreTitle}
          description={homepage.ourStoreDescription}
          slides={homepage.ourStoreSlides}
        />
      )}
      {homepage.showWhatsApp && (
        <WhatsAppCTA
          title={homepage.whatsappTitle}
          description={homepage.whatsappDescription}
          buttonLabel={homepage.whatsappButton}
        />
      )}
      {homepage.showReviews && <ReviewVideoSection />}
      
      {homepage.showPujaFardo && <PujaFardoCTA />}
      
     
      
      <WhatsAppFloat />
    </>
  )
}
