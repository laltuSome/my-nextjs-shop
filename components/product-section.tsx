"use client"

import Image from "next/image"
import Link from "next/link"
import { ArrowRight } from "lucide-react"
import { useStoreSettings } from "@/components/store-settings-provider"
import { Button } from "@/components/ui/button"
import type { Product } from "@/lib/types"

interface ProductSectionProps {
  title: string
  subtitle?: string
  products: Product[]
  viewAllHref?: string
}

export function ProductSection({ title, subtitle, products, viewAllHref }: ProductSectionProps) {
  const settings = useStoreSettings()
  const whatsappNumber = settings.whatsappNumber.replace(/\D/g, "")
  const getOrderHref = (product: Product) => whatsappNumber
    ? `https://wa.me/${whatsappNumber}?text=${encodeURIComponent(`Hello, I am interested in ${product.title}.`)}`
    : `/checkout?productId=${encodeURIComponent(String(product.id))}`
  if (products.length === 0) return null

  return (
    <section className="mx-auto max-w-7xl px-4 py-16">
      {/* Header Section */}
      <div className="mb-10 flex items-end justify-between border-b pb-6">
        <div>
          <h2 className="font-serif text-3xl font-bold text-[#772237] md:text-5xl">{title}</h2>
          {subtitle && <p className="mt-2 text-lg text-muted-foreground italic">{subtitle}</p>}
        </div>
        {viewAllHref && (
          <Link href={viewAllHref} className="hidden sm:block">
            <Button variant="ghost" className="gap-2 text-[#772237] hover:bg-[#772237]/10 font-bold text-lg">
              View All <ArrowRight className="h-5 w-5" />
            </Button>
          </Link>
        )}
      </div>

      {/* Grid Layout - Fixed 3 Columns on Desktop */}
  <div className="grid gap-6 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3">
        {products.map((product) => (
          <div key={product.id} className="group flex flex-col bg-white rounded-3xl border border-gray-100 p-4 hover:shadow-xl transition-all duration-300">
            
            {/* Image Container */}
            <Link href={`/product/${product.slug}`} className="relative mb-5 flex aspect-square items-center justify-center overflow-hidden rounded-2xl bg-muted">
              {product.image ? <Image
                src={product.image}
                alt={product.title}
                fill
                sizes="(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 33vw"
                unoptimized
                className="object-cover transition-transform duration-500 group-hover:scale-105"
              /> : <span className="text-sm text-muted-foreground">Image unavailable</span>}
            </Link>

            {/* Info Section */}
            <div className="flex-grow space-y-2 mb-6">
              <Link href={`/product/${product.slug}`}>
                <h3 className="text-2xl font-bold text-gray-800 line-clamp-1 hover:text-[#772237] transition-colors">
                  {product.title}
                </h3>
              </Link>
              <div className="flex items-baseline gap-2">
                <span className="text-3xl font-black text-primary">
                  {settings.currencySymbol}{Number(product.salePrice ?? product.price).toFixed(2)}
                </span>
                {product.salePrice !== undefined && product.salePrice < product.price && (
                  <span className="text-sm text-muted-foreground line-through">{settings.currencySymbol}{Number(product.price).toFixed(2)}</span>
                )}
              </div>
            </div>

            {/* Action Buttons - View & Order */}
            <div className="mt-auto grid grid-cols-2 gap-2">
              <Button asChild variant="outline" className="h-11 w-full rounded-xl font-semibold">
                <Link href={`/product/${product.slug}`}>Details</Link>
              </Button>
              <Button asChild className="h-11 w-full rounded-xl font-semibold">
                <a href={getOrderHref(product)} target={whatsappNumber ? "_blank" : undefined} rel={whatsappNumber ? "noopener noreferrer" : undefined}>
                  {whatsappNumber ? "Order on WhatsApp" : "Order"}
                </a>
              </Button>
            </div>
          </div>
        ))}
      </div>

      {/* View All for Mobile */}
      {viewAllHref && (
        <div className="mt-10 text-center sm:hidden">
          <Link href={viewAllHref}>
            <Button className="w-full py-6 bg-[#772237] text-white font-bold rounded-xl">
              View All Products <ArrowRight className="h-5 w-5 ml-2" />
            </Button>
          </Link>
        </div>
      )}
    </section>
  )
}
