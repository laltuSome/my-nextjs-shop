import type { Metadata } from "next"
import { notFound } from "next/navigation"
import { getProductBySlug, getProducts, getProductPaymentSettings } from "@/lib/store-api"
import { ProductDetail } from "@/components/product-detail"
import { ProductSection } from "@/components/product-section"
import { WhatsAppFloat } from "@/components/whatsapp-float"

export const revalidate = 10;

interface Props {
  params: Promise<{ slug: string }>
  searchParams: Promise<{ variation?: string }>
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params
  const product = await getProductBySlug(slug)
  if (!product) return { title: "Product Not Found" }
  return {
    title: product.seoTitle || product.title,
    description: product.metaDescription || product.excerpt,
    alternates: product.canonicalUrl ? { canonical: product.canonicalUrl } : undefined,
    robots: product.noindex ? { index: false, follow: false } : undefined,
  }
}

export default async function ProductPage({ params, searchParams }: Props) {
  const [{ slug }, query] = await Promise.all([params, searchParams])
  const requestedVariationId = Number(query.variation)
  
  // ১. মেইন প্রোডাক্ট ডাটা আনা
  const product = await getProductBySlug(slug)
  if (!product) notFound()

  const [paymentSettings, { products: related }] = await Promise.all([
    getProductPaymentSettings(),
    getProducts(),
  ])
  const relatedProducts = related
    .filter((p) => p.id !== product.id)
    .slice(0, 4)

  return (
    <main className="min-h-screen bg-gray-50/30">
      <ProductDetail
        product={product}
        paymentSettings={paymentSettings}
        initialVariationId={Number.isSafeInteger(requestedVariationId) && requestedVariationId > 0 ? requestedVariationId : undefined}
      />
      
      {relatedProducts.length > 0 && (
        <ProductSection
          title="You May Also Like"
          subtitle="Similar products from our collection"
          products={relatedProducts}
          viewAllHref="/products"
        />
      )}
      <WhatsAppFloat />
    </main>
  )
}
