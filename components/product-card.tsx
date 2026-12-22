"use client"

import Image from "next/image"
import Link from "next/link"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import type { Product } from "@/lib/types"
import { useStoreSettings } from "@/components/store-settings-provider"

interface ProductCardProps {
  product: Product
}

export function ProductCard({ product }: ProductCardProps) {
  const settings = useStoreSettings()
  const whatsappNumber = settings.whatsappNumber.replace(/\D/g, "")
  const hasDiscount = product.salePrice !== undefined && product.salePrice < product.price
  const discountPercent = hasDiscount
    ? Math.round(((product.price - product.salePrice!) / product.price) * 100)
    : 0
  const message = encodeURIComponent(`Hello, I am interested in ${product.title}.`)
  const orderHref = whatsappNumber
    ? `https://wa.me/${whatsappNumber}?text=${message}`
    : `/checkout?productId=${encodeURIComponent(String(product.id))}`

  return (
    <div className="group flex flex-col overflow-hidden rounded-[2rem] border border-gray-100 bg-card shadow-sm transition-all hover:shadow-xl p-4">
      {/* Image Area */}
      <Link href={`/product/${product.slug}`} className="relative mb-4 flex aspect-square items-center justify-center overflow-hidden rounded-2xl bg-muted">
        {product.image ? <Image
          src={product.image}
          alt={product.title}
          fill
          className="object-cover transition-transform duration-500 group-hover:scale-105"
          sizes="(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 33vw"
          unoptimized
        /> : <span className="text-sm text-muted-foreground">Image unavailable</span>}
        
        {/* Badges */}
        <div className="absolute left-2 top-2 flex flex-col gap-1">
          {product.isNewArrival && (
            <Badge className="bg-[#772237] text-white border-none text-[10px]">New</Badge>
          )}
          {hasDiscount && (
            <Badge className="bg-orange-500 text-white border-none text-[10px]">
              -{discountPercent}%
            </Badge>
          )}
        </div>
        {product.isBestseller && (
          <div className="absolute right-2 top-2">
            <Badge className="bg-yellow-500 text-black border-none text-[10px]">Bestseller</Badge>
          </div>
        )}
      </Link>

      {/* Content Area */}
      <div className="flex flex-1 flex-col gap-2">
        <Link href={`/product/${product.slug}`}>
          <h3 className="text-xl font-bold text-gray-800 line-clamp-1 group-hover:text-[#772237] transition-colors leading-tight">
            {product.title}
          </h3>
        </Link>
        
        {product.size && (
          <p className="text-xs text-muted-foreground font-medium uppercase tracking-wider">Size: {product.size}</p>
        )}

        <div className="flex items-baseline gap-2">
                <span className="text-3xl font-black text-primary">
                  {settings.currencySymbol}{Number(product.salePrice ?? product.price).toFixed(2)}
                </span>
                {hasDiscount && (
                  <span className="text-sm text-muted-foreground line-through">{settings.currencySymbol}{Number(product.price).toFixed(2)}</span>
                )}
              </div>

        {/* Action Buttons - 2 Button Row */}
        <div className="mt-auto grid grid-cols-2 gap-2">
          <Button asChild variant="outline" className="h-11 w-full rounded-xl font-semibold">
            <Link href={`/product/${product.slug}`}>Details</Link>
          </Button>
          <Button asChild className="h-11 w-full rounded-xl font-semibold">
            <a href={orderHref} target={whatsappNumber ? "_blank" : undefined} rel={whatsappNumber ? "noopener noreferrer" : undefined}>
              {whatsappNumber ? "Order on WhatsApp" : "Order"}
            </a>
          </Button>
        </div>
      </div>
    </div>
  )
}
