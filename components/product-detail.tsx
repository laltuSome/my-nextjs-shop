"use client"

import Image from "next/image"
import { useState, useMemo } from "react"
import { Phone, ChevronLeft, Truck, Shield, RotateCcw, Maximize2, X } from "lucide-react"
import Link from "next/link"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Separator } from "@/components/ui/separator"
import type { Product } from "@/lib/types"
import { useStoreSettings } from "@/components/store-settings-provider"

// ভেরিয়েন্টের জন্য ইন্টারফেস (আলাদা প্রোডাক্টের জন্য)
interface Variant {
  size: string
  slug: string
}

interface ProductDetailProps {
  product: Product
  variants?: Variant[] // সার্ভার থেকে আসা রিলেটেড সাইজগুলো
}

export function ProductDetail({ product, variants = [] }: ProductDetailProps) {
  const [selectedImage, setSelectedImage] = useState(0)
  const [showSizeGuide, setShowSizeGuide] = useState(false)
  const settings = useStoreSettings()
  const whatsappNumber = settings.whatsappNumber.replace(/\D/g, "")
  const checkoutHref = `/checkout?productId=${encodeURIComponent(String(product.id))}`

  // ১. ইমেজ গ্যালারি সেটআপ
  const allImages = useMemo(() => {
    return [
      ...(product.image ? [{ url: product.image, alt: product.title }] : []),
      ...product.gallery.filter((image) => Boolean(image.url)),
    ]
  }, [product])

  // ২. প্রাইস লজিক
  const currentPrice = product.price
  const currentSalePrice = product.salePrice
  const hasDiscount = currentSalePrice && currentSalePrice < currentPrice
  const discountPercent = hasDiscount
    ? Math.round(((currentPrice - currentSalePrice!) / currentPrice) * 100)
    : 0

  // ৩. ডাইনামিক হোয়াটসঅ্যাপ লিঙ্ক
  const waLink = useMemo(() => {
    const message = encodeURIComponent(
      `Hello, I am interested in ${product.title}.\nSize: ${product.size || "N/A"}\nPrice: ${settings.currencySymbol}${currentSalePrice ?? currentPrice}`
    )
    return whatsappNumber ? `https://wa.me/${whatsappNumber}?text=${message}` : checkoutHref
  }, [product, currentPrice, currentSalePrice, whatsappNumber, checkoutHref])

  return (
    <section className="mx-auto max-w-7xl px-4 py-8 relative">
      {/* Breadcrumb */}
      <nav className="mb-6 flex items-center gap-2 text-sm text-muted-foreground">
        <Link href="/" className="hover:text-primary">Home</Link>
        <span>/</span>
        <Link href="/products" className="hover:text-primary">Products</Link>
        <span>/</span>
        <span className="text-foreground">{product.title}</span>
      </nav>

      <Link href="/products" className="mb-6 inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-primary">
        <ChevronLeft className="h-4 w-4" /> Back to Products
      </Link>

      <div className="flex flex-col gap-10 lg:flex-row">
        {/* Image Gallery */}
        <div className="flex-1">
          <div className="relative flex aspect-square items-center justify-center overflow-hidden rounded-xl bg-muted">
            {allImages.length ? <Image
              src={allImages[selectedImage]?.url || allImages[0].url}
              alt={allImages[selectedImage]?.alt || product.title}
              fill
              className="object-cover"
              priority
              sizes="(max-width: 1024px) 100vw, 50vw"
              unoptimized
            /> : <span className="text-sm text-muted-foreground">Image unavailable</span>}
            {hasDiscount && (
              <Badge className="absolute left-3 top-3 bg-destructive text-destructive-foreground">
                -{discountPercent}% OFF
              </Badge>
            )}
          </div>
          {allImages.length > 1 && (
            <div className="mt-4 flex gap-3 overflow-x-auto pb-2">
              {allImages.map((img, i) => (
                <button
                  key={i}
                  onClick={() => setSelectedImage(i)}
                  className={`relative h-20 w-20 shrink-0 overflow-hidden rounded-lg border-2 transition-colors ${
                    i === selectedImage ? "border-primary" : "border-border"
                  }`}
                >
                  <Image src={img.url} alt={img.alt} fill unoptimized className="object-cover" sizes="80px" />
                </button>
              ))}
            </div>
          )}
        </div>

        {/* Product Info */}
        <div className="flex flex-1 flex-col gap-5">
          <div className="flex flex-wrap gap-2">
            {product.isNewArrival && <Badge className="bg-accent text-accent-foreground">New Arrival</Badge>}
            {product.isBestseller && <Badge className="bg-primary text-primary-foreground">Bestseller</Badge>}
            {product.categories.map((cat) => (
              <Badge key={cat.id} variant="outline">{cat.name}</Badge>
            ))}
          </div>

          <h1 className="font-serif text-3xl font-bold text-foreground md:text-4xl">{product.title}</h1>

          {/* Price Display */}
          <div className="flex items-baseline gap-3">
            <span className="text-3xl font-bold text-primary">
              {settings.currencySymbol}{Number(hasDiscount ? currentSalePrice : currentPrice).toFixed(2)}
            </span>
            {hasDiscount && (
              <span className="text-xl text-muted-foreground line-through">{settings.currencySymbol}{Number(currentPrice).toFixed(2)}</span>
            )}
          </div>

          <Separator />

          {/* Size Selection */}
          <div className="flex flex-col gap-4">
            <div className="flex justify-between items-center">
              <span className="text-sm font-bold text-foreground uppercase tracking-wider">Available Sizes:</span>
              
              {/* Size Guide Trigger */}
              {product.size_guide && <button
                type="button"
                onClick={() => setShowSizeGuide(true)}
                className="flex items-center gap-1 text-xs font-bold text-primary hover:underline"
              >
                <Maximize2 className="h-3 w-3" /> Size Guide
              </button>}
            </div>

            {variants.length > 1 ? (
              <div className="flex flex-wrap gap-3">
                {variants.map((v, index) => (
                  <Link
                    key={index}
                    href={`/product/${v.slug}`}
                    className={`min-w-[60px] px-4 py-2 rounded-lg border-2 font-bold transition-all text-center flex items-center justify-center ${
                      v.slug === product.slug
                        ? "border-primary bg-primary/10 text-primary"
                        : "border-border text-muted-foreground hover:border-primary"
                    }`}
                  >
                    {v.size}
                  </Link>
                ))}
              </div>
            ) : (
              product.size && (
                <div className="flex items-center gap-3">
                  <span className="px-4 py-2 rounded-lg border-2 border-primary bg-primary/10 text-primary font-bold">
                    {product.size}
                  </span>
                </div>
              )
            )}
          </div>

          <div className="flex flex-col gap-3">
            {product.material && (
              <div className="flex items-center gap-3">
                <span className="w-20 text-sm font-medium text-muted-foreground">Material</span>
                <span className="text-sm text-foreground">{product.material}</span>
              </div>
            )}
          </div>

          <Separator />

          {/* WhatsApp Button */}
          <Button asChild size="lg" className="w-full gap-2 rounded-xl py-7 text-lg">
            <a href={waLink} target={whatsappNumber ? "_blank" : undefined} rel={whatsappNumber ? "noopener noreferrer" : undefined}>
              <Phone className="h-5 w-5" />
              {whatsappNumber ? "Book via WhatsApp" : "Order now"}
            </a>
          </Button>

          {/* Trust badges */}
          <div className="grid grid-cols-3 gap-3">
            <div className="flex flex-col items-center gap-1 rounded-lg bg-muted p-3 text-center">
              <Truck className="h-5 w-5 text-primary" />
              <span className="text-[10px] md:text-xs text-muted-foreground leading-tight">Fast Delivery</span>
            </div>
            <div className="flex flex-col items-center gap-1 rounded-lg bg-muted p-3 text-center">
              <Shield className="h-5 w-5 text-primary" />
              <span className="text-[10px] md:text-xs text-muted-foreground leading-tight">Quality Check</span>
            </div>
            <div className="flex flex-col items-center gap-1 rounded-lg bg-muted p-3 text-center">
              <RotateCcw className="h-5 w-5 text-primary" />
              <span className="text-[10px] md:text-xs text-muted-foreground leading-tight">Easy Returns</span>
            </div>
          </div>

          <Separator />

          <div>
            <h2 className="mb-3 text-lg font-bold text-foreground">Description</h2>
            <p className="whitespace-pre-line text-sm leading-relaxed text-muted-foreground">
              {product.description.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim()}
            </p>
          </div>
        </div>
      </div>

      {/* --- Size Guide Popup Modal --- */}
      {showSizeGuide && product.size_guide && (
        <div className="fixed inset-0 z-[999] flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm animate-in fade-in duration-300">
          <div className="relative bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-hidden shadow-2xl scale-in-center animate-in zoom-in duration-300">
            {/* Close Button */}
            <button 
              onClick={() => setShowSizeGuide(false)}
              className="absolute right-4 top-4 z-10 p-2 bg-white/90 rounded-full hover:bg-white shadow-md transition-colors"
            >
              <X className="h-5 w-5 text-gray-800" />
            </button>
            
            {/* Image Content */}
            <div className="overflow-y-auto max-h-[90vh] p-2">
               <div className="relative w-full aspect-[3/4] md:aspect-square">
                <Image 
                  src={product.size_guide || ""} 
                  alt="Size Guide"
                  fill
                  unoptimized
                  className="object-contain"
                />
              </div>
              <div className="p-4 text-center border-t">
                <p className="font-bold text-gray-800">Size Measurement Guide</p>
                <p className="text-xs text-muted-foreground">Please refer to this chart before placing your order.</p>
              </div>
            </div>
          </div>
          {/* Overlay Click to Close */}
          <div className="absolute inset-0 -z-10" onClick={() => setShowSizeGuide(false)}></div>
        </div>
      )}
    </section>
  )
}
