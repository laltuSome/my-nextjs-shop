"use client"

import Image from "next/image"
import { useState, useMemo, useEffect, type FormEvent } from "react"
import { Phone, ChevronLeft, Truck, Shield, RotateCcw, Maximize2, X, QrCode } from "lucide-react"
import Link from "next/link"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Separator } from "@/components/ui/separator"
import type { Product, ProductVariation } from "@/lib/types"
import type { ProductPaymentSettings } from "@/lib/store-api"
import { shouldUnoptimizeImage } from "@/lib/image-utils"
import { ProductRating } from "@/components/product-rating"
import { ProductReviews } from "@/components/product-reviews"

interface ProductDetailProps {
  product: Product
  paymentSettings: ProductPaymentSettings
  initialVariationId?: number
}

interface ProductBookingCheckout {
  id: number
  status: "awaiting_payment" | "awaiting_review" | "confirmed"
  amountDue: number
  unitPrice: number
  depositApplied: number
  paymentType: "booking" | "full" | "free_booking"
  qrImage: string
}

type VariationAttribute = "color" | "material" | "size"

export function ProductDetail({ product, paymentSettings, initialVariationId }: ProductDetailProps) {
  const variations = product.variations ?? []
  const [selectedImage, setSelectedImage] = useState(0)
  const [showSizeGuide, setShowSizeGuide] = useState(false) // পপআপ স্টেট
  const [selectedVariationId, setSelectedVariationId] = useState<number | null>(
    variations.find((variation) => variation.id === initialVariationId)?.id ?? variations[0]?.id ?? null,
  )
  const [whatsAppAfterBooking, setWhatsAppAfterBooking] = useState(false)
  const [customerName, setCustomerName] = useState("")
  const [customerPhone, setCustomerPhone] = useState("")
  const [paymentReference, setPaymentReference] = useState("")
  const [checkout, setCheckout] = useState<ProductBookingCheckout | null>(null)
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [bookingError, setBookingError] = useState("")
  const currentVariation = variations.find((variation) => variation.id === selectedVariationId) ?? variations[0]

  const allImages = useMemo(() => {
    return [
      { url: currentVariation?.image || product.image, alt: product.title },
      ...product.gallery
    ]
  }, [product, currentVariation?.image])

  const currentPrice = currentVariation?.price ?? product.price
  const currentSalePrice = currentVariation?.salePrice ?? product.salePrice
  const hasDiscount = currentSalePrice != null && currentSalePrice > 0 && currentSalePrice < currentPrice
  const displayPrice = hasDiscount ? currentSalePrice : currentPrice
  const currentColor = currentVariation?.color ?? product.color ?? ""
  const currentMaterial = currentVariation?.material ?? product.material ?? ""
  const currentSize = currentVariation?.size ?? product.size ?? ""
  const bookingAmountUnavailable = paymentSettings.bookingAmount >= displayPrice
  const outOfStock = currentVariation ? currentVariation.stock < 1 : (product.stock ?? 0) < 1
  const discountPercent = hasDiscount
    ? Math.round(((currentPrice - currentSalePrice!) / currentPrice) * 100)
    : 0

  const waLink = useMemo(() => {
    const bookingDetails = checkout
      ? `\nBooking: #${checkout.id}\nBooking type: ${checkout.paymentType}\n${paymentReference.trim() ? `UPI reference: ${paymentReference.trim()}\n` : ""}`
      : ""
    const message = encodeURIComponent(
      `Namaskar! I want to order "${product.title}".\nColor: ${currentColor || "N/A"}\nMaterial: ${currentMaterial || "N/A"}\nSize: ${currentSize || "N/A"}\nPrice: Rs ${displayPrice}${bookingDetails}\nPlease confirm availability.`
    )
    return `https://wa.me/918637824619?text=${message}`
  }, [product.title, currentColor, currentMaterial, currentSize, displayPrice, checkout, paymentReference])

  useEffect(() => {
    const variationId = variations.find((variation) => variation.id === initialVariationId)?.id ?? variations[0]?.id ?? null
    setSelectedVariationId(variationId)
    setSelectedImage(0)
    setCheckout(null)
    setPaymentReference("")
    setWhatsAppAfterBooking(false)
    const url = new URL(window.location.href)
    if (variationId === null) url.searchParams.delete("variation")
    else url.searchParams.set("variation", String(variationId))
    window.history.replaceState({}, "", url)
  }, [product.id, initialVariationId])

  useEffect(() => {
    if (selectedVariationId === null) return
    const url = new URL(window.location.href)
    url.searchParams.set("variation", String(selectedVariationId))
    window.history.replaceState({}, "", url)
  }, [selectedVariationId])

  const optionValues = (attribute: VariationAttribute) => Array.from(new Set(
    variations.map((variation) => variation[attribute]).filter((value): value is string => Boolean(value)),
  ))

  const selectVariationOption = (attribute: VariationAttribute, value: string) => {
    const matchesCurrent = (variation: ProductVariation) =>
      (attribute === "color" || !currentColor || variation.color === currentColor)
      && (attribute === "material" || !currentMaterial || variation.material === currentMaterial)
      && (attribute === "size" || !currentSize || variation.size === currentSize)
    const match = variations.find((variation) => variation[attribute] === value && matchesCurrent(variation))
      ?? variations.find((variation) => variation[attribute] === value)
    if (match) {
      setSelectedVariationId(match.id)
      setSelectedImage(0)
      setCheckout(null)
      setPaymentReference("")
      setWhatsAppAfterBooking(false)
    }
  }

  const startPayment = async (paymentType: "booking" | "full", continueOnWhatsApp = false) => {
    setWhatsAppAfterBooking(continueOnWhatsApp)
    const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL?.replace(/\/$/, "")
    if (!baseUrl) {
      setBookingError("Payment service is not configured. Please contact the store.")
      setWhatsAppAfterBooking(false)
      return
    }
    if (!customerName.trim() || !customerPhone.trim()) {
      setBookingError("Enter your name and phone number to continue.")
      setWhatsAppAfterBooking(false)
      return
    }
    setIsSubmitting(true)
    setBookingError("")
    try {
      const response = await fetch(`${baseUrl}/product-bookings`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          productId: product.id,
          variationId: currentVariation?.id ?? null,
          paymentType,
          name: customerName.trim(),
          phone: customerPhone.trim(),
        }),
      })
      const result = await response.json()
      if (!response.ok) throw new Error(result.message || "Could not start product payment.")
      setCheckout(result.booking as ProductBookingCheckout)
    } catch (error) {
      setBookingError(error instanceof Error ? error.message : "Could not start product payment.")
      setWhatsAppAfterBooking(false)
    } finally {
      setIsSubmitting(false)
    }
  }

  const submitPaymentReference = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    const baseUrl = process.env.NEXT_PUBLIC_API_BASE_URL?.replace(/\/$/, "")
    if (!baseUrl || !checkout) return
    setIsSubmitting(true)
    setBookingError("")
    try {
      const response = await fetch(`${baseUrl}/product-bookings/${checkout.id}/payment`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ reference: paymentReference.trim() }),
      })
      const result = await response.json()
      if (!response.ok) throw new Error(result.message || "Could not submit payment reference.")
      setCheckout({ ...checkout, status: "awaiting_review" })
    } catch (error) {
      setBookingError(error instanceof Error ? error.message : "Could not submit payment reference.")
    } finally {
      setIsSubmitting(false)
    }
  }

  const handleWhatsAppBooking = () => {
    if (checkout) {
      setWhatsAppAfterBooking(true)
      return
    }
    void startPayment("booking", true)
  }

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
          <div className="relative aspect-square overflow-hidden rounded-xl bg-muted">
            <Image
              src={allImages[selectedImage]?.url || product.image}
              alt={allImages[selectedImage]?.alt || product.title}
              fill
              unoptimized={shouldUnoptimizeImage(allImages[selectedImage]?.url || product.image)}
              className="object-cover"
              priority
              sizes="(max-width: 1024px) 100vw, 50vw"
            />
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
                  <Image src={img.url} alt={img.alt} fill unoptimized={shouldUnoptimizeImage(img.url)} className="object-cover" sizes="80px" />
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
          <div className="flex flex-wrap items-center gap-3">
            <ProductRating rating={product.rating} reviewCount={product.reviewCount} />
            <a href="#customer-reviews" className="text-sm font-semibold text-[#772237] hover:underline">
              Read customer reviews
            </a>
          </div>

          {/* Price Display */}
          <div className="flex items-baseline gap-3">
            <span className="text-3xl font-bold text-primary">
              ₹{displayPrice}
            </span>
            {hasDiscount && (
              <span className="text-xl text-muted-foreground line-through">₹{currentPrice}</span>
            )}
          </div>
          <Separator />

          {variations.length > 0 ? (
            <div className="grid gap-4 sm:grid-cols-3">
              {([
                ["color", "Color", currentColor],
                ["material", "Material", currentMaterial],
                ["size", "Size", currentSize],
              ] as const).map(([attribute, label, value]) => {
                const values = optionValues(attribute)
                if (values.length === 0) return null
                return (
                  <label key={attribute} className="grid gap-2 text-sm font-semibold text-foreground">
                    {label}
                    <select
                      value={value}
                      onChange={(event) => selectVariationOption(attribute, event.target.value)}
                      className="h-11 rounded-lg border border-border bg-white px-3"
                    >
                      {values.map((option) => <option key={option} value={option}>{option}</option>)}
                    </select>
                  </label>
                )
              })}
            </div>
          ) : (
            <div className="flex flex-wrap gap-2 text-sm">
              {currentColor && <span className="rounded-full bg-muted px-3 py-1">Color: {currentColor}</span>}
              {currentMaterial && <span className="rounded-full bg-muted px-3 py-1">Material: {currentMaterial}</span>}
              {currentSize && <span className="rounded-full bg-muted px-3 py-1">Size: {currentSize}</span>}
            </div>
          )}

          {product.size_guide && (
            <div className="flex justify-end">
              <button 
                onClick={() => setShowSizeGuide(true)}
                className="text-xs font-bold text-primary flex items-center gap-1 hover:underline"
              >
                <Maximize2 className="h-3 w-3" /> Size Guide
              </button>
            </div>
          )}

          <div className="flex flex-wrap items-center gap-3 text-sm text-muted-foreground">
            {currentVariation?.sku && <span>SKU: {currentVariation.sku}</span>}
            <span className={outOfStock ? "font-semibold text-destructive" : "font-semibold text-emerald-700"}>
              {outOfStock ? "Out of stock" : `In stock: ${currentVariation?.stock ?? product.stock ?? 0}`}
            </span>
          </div>

          <Separator />

          <section className="space-y-4 rounded-2xl border border-[#eee6d3] bg-white p-5 shadow-sm">
            <div className="flex items-center gap-2 text-[#772237]">
              <QrCode className="h-5 w-5" />
              <h2 className="text-lg font-bold">Book or pay for this variation</h2>
            </div>
            {!paymentSettings.bookingEnabled || (paymentSettings.qrImage && paymentSettings.bookingEnabled) || paymentSettings.fullPaymentEnabled ? (
              <>
                <p className="text-sm leading-6 text-muted-foreground">
                  {paymentSettings.qrImage
                    ? "The QR is the store's static UPI QR. Pay the exact amount shown in your UPI app; the store will verify your transaction reference manually."
                    : paymentSettings.bookingEnabled
                      ? "The store QR is not configured. A confirmed booking deposit can still cover a zero balance; any remaining payment requires the store QR."
                      : "Booking payments are currently turned off, so you can reserve this product for free."}
                </p>
                <div className="grid gap-3 sm:grid-cols-2">
                  <label className="grid gap-1 text-sm font-medium">
                    Your name
                    <input
                      value={customerName}
                      onChange={(event) => setCustomerName(event.target.value)}
                      maxLength={160}
                      autoComplete="name"
                      className="h-11 rounded-lg border border-border px-3"
                    />
                  </label>
                  <label className="grid gap-1 text-sm font-medium">
                    Phone number
                    <input
                      type="tel"
                      value={customerPhone}
                      onChange={(event) => setCustomerPhone(event.target.value)}
                      maxLength={16}
                      autoComplete="tel"
                      className="h-11 rounded-lg border border-border px-3"
                    />
                  </label>
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                  {!paymentSettings.bookingEnabled && (
                    <Button type="button" disabled={isSubmitting || outOfStock} onClick={() => startPayment("booking")} className="h-12 w-full min-w-0 whitespace-normal rounded-xl px-2 text-center leading-tight bg-[#772237] font-bold text-white hover:bg-[#5f1c2d]">
                      Book for free
                    </Button>
                  )}
                  {paymentSettings.bookingEnabled && paymentSettings.qrImage && (bookingAmountUnavailable ? (
                    <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-800 sm:col-span-2">
                      The configured booking amount is not lower than this variation price. Please use full payment or contact the store.
                    </p>
                  ) : (
                    <Button type="button" disabled={isSubmitting || outOfStock} onClick={() => startPayment("booking")} className="h-12 w-full min-w-0 whitespace-normal rounded-xl px-2 text-center leading-tight bg-[#772237] font-bold text-white hover:bg-[#5f1c2d]">
                      Book for ₹{paymentSettings.bookingAmount.toFixed(2)}
                    </Button>
                  ))}
                  {paymentSettings.fullPaymentEnabled && (
                    <Button type="button" disabled={isSubmitting} onClick={() => startPayment("full")} className="h-12 w-full min-w-0 whitespace-normal rounded-xl px-2 text-center leading-tight bg-[#ed701d] font-bold text-white hover:bg-[#d65f12]">
                      Pay full / remaining balance · ₹{displayPrice.toFixed(2)}
                    </Button>
                  )}
                </div>
              </>
            ) : (
              <p className="text-sm text-muted-foreground">Product payments are not configured yet. Please contact the store.</p>
            )}

            {bookingError && <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{bookingError}</p>}

            {checkout && (
              <div className="grid gap-5 rounded-xl bg-[#fff8e7] p-4 sm:grid-cols-[180px_1fr]">
                {checkout.status !== "confirmed" && checkout.qrImage && (
                  <img src={checkout.qrImage} alt="Store UPI payment QR code" className="mx-auto aspect-square w-44 rounded-lg bg-white object-contain p-2" />
                )}
                <div className="space-y-3">
                  <p className="font-bold text-[#772237]">
                    Booking #{checkout.id}
                    {checkout.status === "confirmed" ? " · Confirmed" : ` · Pay ₹${checkout.amountDue.toFixed(2)}`}
                  </p>
                  <p className="text-sm font-semibold text-foreground">
                    Product price: ₹{checkout.unitPrice.toFixed(2)}
                  </p>
                  {checkout.paymentType === "booking" && checkout.status !== "confirmed" && (
                    <p className="text-sm text-muted-foreground">
                      Booking amount to pay now: ₹{checkout.amountDue.toFixed(2)}. This advance is adjusted when you purchase.
                    </p>
                  )}
                  {checkout.paymentType === "free_booking" ? (
                    <p role="status" className="rounded-lg bg-white p-3 text-sm font-medium text-emerald-800">
                      Your free booking is confirmed and one unit has been reserved.
                    </p>
                  ) : checkout.depositApplied > 0 && (
                    <p className="text-sm text-muted-foreground">
                      Confirmed booking deposit adjusted: ₹{checkout.depositApplied.toFixed(2)}. Remaining balance: ₹{checkout.amountDue.toFixed(2)}.
                    </p>
                  )}
                  {checkout.status === "confirmed" && checkout.paymentType === "full" && (
                    <p role="status" className="rounded-lg bg-white p-3 text-sm font-medium text-emerald-800">
                      {checkout.depositApplied > 0
                        ? "Your confirmed deposit covers the full current price; no further payment is due."
                        : "Your purchase is confirmed; no payment was due."}
                    </p>
                  )}
                  {checkout.status !== "confirmed" && (
                    <p className="text-sm text-muted-foreground">Scan the QR and enter exactly ₹{checkout.amountDue.toFixed(2)} in your UPI app.</p>
                  )}
                  {checkout.status === "awaiting_review" ? (
                    <p role="status" className="rounded-lg bg-white p-3 text-sm font-medium text-emerald-800">
                      Payment reference submitted. Your booking is awaiting manual verification and is not confirmed yet.
                    </p>
                  ) : checkout.status === "awaiting_payment" ? (
                    <form onSubmit={submitPaymentReference} className="space-y-2">
                      <label className="grid gap-1 text-sm font-medium">
                        UPI transaction reference / UTR
                        <input
                          required
                          minLength={6}
                          maxLength={100}
                          value={paymentReference}
                          onChange={(event) => setPaymentReference(event.target.value)}
                          className="h-11 rounded-lg border border-border bg-white px-3"
                        />
                      </label>
                      <Button type="submit" disabled={isSubmitting} className="rounded-lg bg-[#772237] text-white hover:bg-[#5f1c2d]">
                        Submit reference for verification
                      </Button>
                    </form>
                  ) : null}
                </div>
              </div>
            )}
          </section>

          <Separator />

          {/* WhatsApp Button */}
          {whatsAppAfterBooking && checkout && checkout.status !== "awaiting_payment" ? (
            <a href={waLink} target="_blank" rel="noopener noreferrer">
              <Button size="lg" className="w-full bg-[#25D366] text-[#fff] hover:bg-[#1da851] gap-2 text-lg py-7 rounded-xl shadow-lg shadow-green-200">
                <Phone className="h-5 w-5" />
                Book via WhatsApp
              </Button>
            </a>
          ) : (
            <Button
              type="button"
              disabled={isSubmitting || (whatsAppAfterBooking && checkout?.status === "awaiting_payment")}
              onClick={handleWhatsAppBooking}
              className="w-full bg-[#25D366] text-[#fff] hover:bg-[#1da851] gap-2 text-lg py-7 rounded-xl shadow-lg shadow-green-200"
            >
              <Phone className="h-5 w-5" />
              Book via WhatsApp
            </Button>
          )}
          {whatsAppAfterBooking && checkout?.status === "awaiting_payment" && (
            <p className="text-center text-sm text-muted-foreground">
              Complete booking payment and submit the UPI reference above to continue to WhatsApp.
            </p>
          )}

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
            <div
              className="prose prose-sm text-muted-foreground leading-relaxed"
              dangerouslySetInnerHTML={{ __html: product.description }}
            />
          </div>
        </div>
      </div>

      <ProductReviews product={product} />

      {/* --- Size Guide Popup Modal --- */}
      {showSizeGuide && (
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
                  src={product.size_guide || "/images/default-size-guide.jpg"} 
                  alt="Size Guide"
                  fill
                  unoptimized={shouldUnoptimizeImage(product.size_guide || "/images/default-size-guide.jpg")}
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