import type { Metadata } from "next"
import Link from "next/link"
import Image from "next/image"
import { ChevronLeft } from "lucide-react"
import { getProducts, getCategories } from "@/lib/wordpress"
import { getStoreSettings } from "@/lib/store-settings"
import { ProductCard } from "@/components/product-card"
import { WhatsAppFloat } from "@/components/whatsapp-float"

interface Props {
  params: Promise<{ slug: string }>
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params
  const [categories, settings] = await Promise.all([getCategories(), getStoreSettings()])
  const cat = categories.find((c) => c.slug === slug)
  const canonical = new URL(`/category/${encodeURIComponent(slug)}`, settings.websiteUrl)
  const title = cat ? cat.name : "Category"
  const description = cat?.description || settings.seoDescription
  return {
    title,
    description,
    alternates: { canonical },
    robots: { index: settings.robots.index, follow: settings.robots.follow },
    openGraph: { title, description, url: canonical, siteName: settings.websiteName, type: "website", images: cat?.image ? [{ url: cat.image, alt: cat.name }] : [] },
  }
}

export default async function CategoryPage({ params }: Props) {
  const { slug } = await params
  const [categories, { products }] = await Promise.all([
    getCategories(),
    getProducts({ category: slug }),
  ])
  const category = categories.find((c) => c.slug === slug)
  const categoryName = category?.name || slug.charAt(0).toUpperCase() + slug.slice(1)

  return (
    <>
      <section className="mx-auto max-w-7xl px-4 py-8">
        
        {/* 1. Breadcrumb First */}
        <nav className="mb-4 flex items-center gap-2 text-sm font-medium text-muted-foreground" aria-label="Breadcrumb">
          <Link href="/" className="hover:text-[#772237]">Home</Link>
          <span>/</span>
          <span className="text-[#772237] font-bold">{categoryName}</span>
        </nav>

        {/* 2. Title Second */}
        <div className="mb-6">
          <h1 className="font-serif text-4xl md:text-5xl font-black text-foreground uppercase tracking-tight">
            {categoryName}
          </h1>
          {category?.description && (
            <p className="mt-2 text-lg text-muted-foreground italic">{category.description}</p>
          )}
          <p className="mt-1 text-sm font-bold text-[#ed701d]">{products.length} Products Found</p>
        </div>

        {category?.image && <div className="relative mb-10 h-[200px] w-full overflow-hidden rounded-xl bg-muted md:h-[300px]">
          <Image src={category.image} alt={category.name} fill sizes="100vw" unoptimized className="object-cover" />
        </div>}

        {/* 4. Product Grid */}
        {products.length > 0 ? (
          <div className="grid gap-8 grid-cols-2 md:grid-cols-3">
            {products.map((product) => (
              <ProductCard key={product.id} product={product} />
            ))}
          </div>
        ) : (
          <div className="flex flex-col items-center gap-4 py-20 text-center bg-gray-50 rounded-3xl">
            <p className="text-lg text-muted-foreground">No products found in this category.</p>
            <Link href="/" className="font-bold text-[#772237] underline">
              Back to Home
            </Link>
          </div>
        )}
      </section>
      
      <WhatsAppFloat />
    </>
  )
}
