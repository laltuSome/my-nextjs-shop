import type { Metadata } from "next"
import { notFound } from "next/navigation"
import { getProductBySlug, getProducts, getProductVariants } from "@/lib/wordpress"
import { ProductDetail } from "@/components/product-detail"
import { ProductSection } from "@/components/product-section"
import { WhatsAppFloat } from "@/components/whatsapp-float"
import { getStoreSettings } from "@/lib/store-settings"

export const revalidate = 10

interface Props {
  params: Promise<{ slug: string }>
}

function safeCanonical(value: string | undefined, fallback: URL): URL {
  if (!value) return fallback
  try {
    const url = new URL(value, fallback)
    return url.protocol === "https:" || url.protocol === "http:" ? url : fallback
  } catch {
    return fallback
  }
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params
  const [product, settings] = await Promise.all([getProductBySlug(slug), getStoreSettings()])
  if (!product) return { title: "Product not found", robots: { index: false, follow: false } }
  const canonical = safeCanonical(product.canonicalUrl, new URL(`/product/${encodeURIComponent(product.slug)}`, settings.websiteUrl))
  const noindex = product.noindex === true
  const title = product.seoTitle || product.title
  const description = product.seoDescription || product.excerpt || settings.seoDescription
  return {
    metadataBase: new URL(settings.websiteUrl),
    title,
    description,
    alternates: { canonical },
    robots: { index: settings.robots.index && !noindex, follow: settings.robots.follow && !noindex },
    openGraph: { title, description, url: canonical, siteName: settings.websiteName, images: product.image ? [{ url: product.image, alt: product.title }] : [], type: "website" },
    twitter: { card: "summary_large_image", title, description, images: product.image ? [product.image] : [] },
  }
}

export default async function ProductPage({ params }: Props) {
  const { slug } = await params
  const product = await getProductBySlug(slug)
  if (!product) notFound()
  const [variants, { products: related }, settings] = await Promise.all([
    getProductVariants(product),
    getProducts({ perPage: 100 }),
    getStoreSettings(),
  ])
  const relatedProducts = related.filter((item) => item.id !== product.id).slice(0, 4)
  const canonical = safeCanonical(product.canonicalUrl, new URL(`/product/${encodeURIComponent(product.slug)}`, settings.websiteUrl)).toString()
  const structuredData = JSON.stringify(product.schemaJson && typeof product.schemaJson === "object" ? product.schemaJson : {
    "@context": "https://schema.org",
    "@type": "Product",
    name: product.title,
    description: product.excerpt || product.description,
    image: product.image ? [product.image] : undefined,
    brand: { "@type": "Brand", name: settings.websiteName },
    offers: {
      "@type": "Offer",
      url: canonical,
      priceCurrency: "INR",
      price: Number(product.salePrice ?? product.price).toFixed(2),
      availability: product.stock !== undefined && product.stock <= 0 ? "https://schema.org/OutOfStock" : "https://schema.org/InStock",
    },
  }).replace(/</g, "\\u003c")

  return (
    <main className="min-h-screen bg-background">
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: structuredData }} />
      <ProductDetail product={product} variants={variants} />
      {relatedProducts.length > 0 && <ProductSection title="You May Also Like" subtitle="More from the current catalog" products={relatedProducts} viewAllHref="/products" />}
      <WhatsAppFloat />
    </main>
  )
}
