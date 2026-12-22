"use client"

import { FormEvent, useState } from "react"
import Link from "next/link"
import { QRCodeSVG } from "qrcode.react"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { cmsApiBase, cmsRequest } from "@/lib/cms-api"
import type { Product } from "@/lib/types"
import { useStoreSettings } from "@/components/store-settings-provider"

type CheckoutProduct = Product & { variants?: NonNullable<Product["variants"]> }
type PlacedOrder = {
  order: { orderNumber: string; total: number; paymentMethod: "cod" | "upi"; paymentStatus: string }
  upiUri: string | null
}

export function OrderCheckout({ product }: { product: CheckoutProduct }) {
  const settings = useStoreSettings()
  const [quantity, setQuantity] = useState(1)
  const [variantId, setVariantId] = useState("")
  const [paymentMethod, setPaymentMethod] = useState<"cod" | "upi">(settings.codEnabled ? "cod" : "upi")
  const [order, setOrder] = useState<PlacedOrder | null>(null)
  const [utr, setUtr] = useState("")
  const [screenshot, setScreenshot] = useState<File | null>(null)
  const [paymentSubmitted, setPaymentSubmitted] = useState(false)
  const [error, setError] = useState("")
  const [busy, setBusy] = useState(false)

  const variant = product.variants?.find((item) => String(item.id) === variantId)
  const unitPrice = variant?.salePrice ?? variant?.regularPrice ?? product.salePrice ?? product.price

  async function placeOrder(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const nativeEvent = event.nativeEvent as KeyboardEvent
    if (nativeEvent.isComposing || nativeEvent.keyCode === 229 || busy) return
    if (!cmsApiBase) return setError("The store checkout API has not been configured yet.")
    const form = new FormData(event.currentTarget)
    const address = {
      line1: String(form.get("addressLine1") || "").trim(),
      line2: String(form.get("addressLine2") || "").trim(),
      city: String(form.get("city") || "").trim(),
      state: String(form.get("state") || "").trim(),
      postalCode: String(form.get("postalCode") || "").trim(),
      country: String(form.get("country") || "").trim(),
    }
    setBusy(true)
    setError("")
    try {
      const result = await cmsRequest<PlacedOrder>("/orders", {
        method: "POST",
        body: JSON.stringify({
          name: String(form.get("name") || "").trim(),
          phone: String(form.get("phone") || "").trim(),
          email: String(form.get("email") || "").trim() || null,
          whatsapp: String(form.get("phone") || "").trim(),
          address,
          paymentMethod,
          items: [{ productId: product.id, quantity, variantId: variantId ? Number(variantId) : null }],
        }),
      })
      setOrder(result)
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "The order could not be placed. Please try again.")
    } finally {
      setBusy(false)
    }
  }

  async function submitPayment(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!order || busy) return
    const body = new FormData()
    body.set("orderNumber", order.order.orderNumber)
    body.set("utr", utr.trim())
    if (screenshot) body.set("screenshot", screenshot)
    setBusy(true)
    setError("")
    try {
      await cmsRequest("/payments/submit", { method: "POST", body })
      setPaymentSubmitted(true)
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Payment details could not be submitted.")
    } finally {
      setBusy(false)
    }
  }

  if (order) {
    return (
      <section className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 py-12" aria-labelledby="order-confirmation-title">
        <div className="rounded-xl border bg-card p-6 text-card-foreground sm:p-8">
          <p className="text-sm font-medium text-muted-foreground">Order reference</p>
          <h1 id="order-confirmation-title" className="mt-2 break-all text-3xl font-semibold">{order.order.orderNumber}</h1>
          <p className="mt-4 leading-relaxed">Total: <strong>{settings.currencySymbol}{Number(order.order.total).toFixed(2)}</strong></p>
          {order.order.paymentMethod === "cod" ? (
            <p className="mt-3 leading-relaxed">Your order is placed. Payment is due on delivery.</p>
          ) : paymentSubmitted ? (
            <p className="mt-3 leading-relaxed" role="status">Payment details are submitted for manual verification. Your order remains unpaid until verified.</p>
          ) : order.upiUri ? (
            <div className="mt-6 flex flex-col gap-6 sm:flex-row sm:items-start">
              <div className="rounded-lg border bg-background p-3">
                <QRCodeSVG value={order.upiUri} size={208} level="M" title="UPI payment QR code" />
              </div>
              <div className="flex-1">
                <h2 className="text-xl font-semibold">Pay with UPI</h2>
                <p className="mt-2 leading-relaxed text-muted-foreground">Scan the QR code for the exact order amount. Submit your UTR after completing payment; the store will verify it before marking the order paid.</p>
                <form className="mt-5 flex flex-col gap-4" onSubmit={submitPayment}>
                  <label className="flex flex-col gap-2 text-sm font-medium" htmlFor="utr">UPI transaction reference (UTR)
                    <Input id="utr" name="utr" value={utr} onChange={(event) => setUtr(event.target.value)} minLength={6} maxLength={120} required autoComplete="off" />
                  </label>
                  <label className="flex flex-col gap-2 text-sm font-medium" htmlFor="payment-screenshot">Payment screenshot (optional)
                    <Input id="payment-screenshot" name="screenshot" type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => setScreenshot(event.target.files?.[0] || null)} />
                  </label>
                  <Button type="submit" disabled={busy || paymentSubmitted}>{busy ? "Submitting…" : "Submit payment details"}</Button>
                </form>
              </div>
            </div>
          ) : (
            <p className="mt-3 leading-relaxed" role="status">The payment QR code is not available. Contact the store before sending payment.</p>
          )}
          {error && <p className="mt-4 text-sm text-destructive" role="alert">{error}</p>}
          <Link href="/products" className="mt-6 inline-flex text-sm font-medium text-primary underline-offset-4 hover:underline">Continue shopping</Link>
        </div>
      </section>
    )
  }

  const hasPaymentMethod = settings.codEnabled || settings.upiEnabled

  return (
    <section className="mx-auto w-full max-w-3xl px-4 py-10" aria-labelledby="checkout-title">
      <div className="rounded-xl border bg-card p-6 text-card-foreground sm:p-8">
        <Link href={`/product/${product.slug}`} className="text-sm text-muted-foreground underline-offset-4 hover:underline">Back to product</Link>
        <h1 id="checkout-title" className="mt-4 text-3xl font-semibold text-balance">Checkout</h1>
        <div className="mt-6 flex gap-4 border-b pb-6">
          {product.image ? <img src={product.image} alt={product.title} className="size-24 rounded-md object-cover" /> : null}
          <div className="flex flex-col gap-1">
            <h2 className="font-medium">{product.title}</h2>
            <p className="text-sm text-muted-foreground">{settings.currencySymbol}{Number(unitPrice).toFixed(2)} each</p>
            {variant && <p className="text-sm text-muted-foreground">Option: {variant.size}</p>}
          </div>
        </div>
        {!cmsApiBase && <p className="mt-5 rounded-md border p-4 text-sm" role="status">Checkout is unavailable until the store API is configured.</p>}
        {!hasPaymentMethod && <p className="mt-5 rounded-md border p-4 text-sm" role="status">The store has not enabled a payment method yet.</p>}
        <form className="mt-6 flex flex-col gap-6" onSubmit={placeOrder}>
          {product.variants && product.variants.length > 0 && (
            <label className="flex flex-col gap-2 text-sm font-medium" htmlFor="variant">Product option
              <select id="variant" className="h-10 rounded-md border border-input bg-background px-3" value={variantId} onChange={(event) => setVariantId(event.target.value)} required>
                <option value="">Choose an option</option>
                {product.variants.map((item) => <option key={item.id} value={item.id} disabled={item.stock !== undefined && item.stock <= 0}>{item.size}{item.stock !== undefined && item.stock <= 0 ? " — unavailable" : ""}</option>)}
              </select>
            </label>
          )}
          <label className="flex flex-col gap-2 text-sm font-medium" htmlFor="quantity">Quantity
            <Input id="quantity" type="number" min={1} max={25} value={quantity} onChange={(event) => setQuantity(Math.max(1, Math.min(25, Number(event.target.value) || 1)))} required />
          </label>
          <fieldset className="flex flex-col gap-4">
            <legend className="font-semibold">Delivery details</legend>
            <label className="flex flex-col gap-2 text-sm font-medium" htmlFor="name">Full name<Input id="name" name="name" maxLength={160} autoComplete="name" required /></label>
            <label className="flex flex-col gap-2 text-sm font-medium" htmlFor="phone">Phone number<Input id="phone" name="phone" type="tel" maxLength={30} autoComplete="tel" required /></label>
            <label className="flex flex-col gap-2 text-sm font-medium" htmlFor="email">Email (optional)<Input id="email" name="email" type="email" maxLength={190} autoComplete="email" /></label>
            <label className="flex flex-col gap-2 text-sm font-medium" htmlFor="addressLine1">Address line 1<Input id="addressLine1" name="addressLine1" maxLength={240} autoComplete="address-line1" required /></label>
            <label className="flex flex-col gap-2 text-sm font-medium" htmlFor="addressLine2">Address line 2 (optional)<Input id="addressLine2" name="addressLine2" maxLength={240} autoComplete="address-line2" /></label>
            <div className="grid gap-4 sm:grid-cols-2">
              <label className="flex flex-col gap-2 text-sm font-medium" htmlFor="city">City<Input id="city" name="city" maxLength={120} autoComplete="address-level2" required /></label>
              <label className="flex flex-col gap-2 text-sm font-medium" htmlFor="state">State or region<Input id="state" name="state" maxLength={120} autoComplete="address-level1" required /></label>
              <label className="flex flex-col gap-2 text-sm font-medium" htmlFor="postalCode">Postal code<Input id="postalCode" name="postalCode" maxLength={16} autoComplete="postal-code" required /></label>
              <label className="flex flex-col gap-2 text-sm font-medium" htmlFor="country">Country<Input id="country" name="country" maxLength={80} autoComplete="country-name" required /></label>
            </div>
          </fieldset>
          <fieldset className="flex flex-col gap-3">
            <legend className="font-semibold">Payment method</legend>
            {settings.codEnabled && <label className="flex items-center gap-2"><input type="radio" name="paymentMethod" value="cod" checked={paymentMethod === "cod"} onChange={() => setPaymentMethod("cod")} /> Cash on delivery</label>}
            {settings.upiEnabled && <label className="flex items-center gap-2"><input type="radio" name="paymentMethod" value="upi" checked={paymentMethod === "upi"} onChange={() => setPaymentMethod("upi")} /> UPI payment</label>}
          </fieldset>
          {error && <p className="text-sm text-destructive" role="alert">{error}</p>}
          <Button type="submit" disabled={busy || !cmsApiBase || !hasPaymentMethod}>{busy ? "Placing order…" : "Place order"}</Button>
          <p className="text-xs leading-relaxed text-muted-foreground">Prices, stock, delivery charges and payment eligibility are confirmed by the store server when you place the order.</p>
        </form>
      </div>
    </section>
  )
}
