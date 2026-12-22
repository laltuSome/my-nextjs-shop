import type { Metadata } from "next"
import Link from "next/link"
import { notFound } from "next/navigation"
import { OrderCheckout } from "@/components/checkout/order-checkout"
import { getProductById } from "@/lib/wordpress"

export const metadata: Metadata = { title: "Checkout", robots: { index: false, follow: false } }

export default async function CheckoutPage({ searchParams }: { searchParams: Promise<{ productId?: string }> }) {
  const { productId } = await searchParams
  if (!productId) {
    return <main className="mx-auto flex min-h-[60vh] max-w-2xl flex-col items-start justify-center gap-4 px-4 py-12"><h1 className="text-3xl font-semibold">Choose a product to continue</h1><Link href="/products" className="text-primary underline-offset-4 hover:underline">Browse products</Link></main>
  }
  const product = await getProductById(productId)
  if (!product) notFound()
  return <main className="min-h-[70vh] bg-background"><OrderCheckout product={product} /></main>
}
