"use client"

import { FormEvent, useMemo, useState } from "react"
import useSWR from "swr"
import { QRCodeSVG } from "qrcode.react"
import { CheckCircle2, Search, Send } from "lucide-react"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { cmsApiBase, cmsRequest } from "@/lib/cms-api"
import { useStoreSettings } from "@/components/store-settings-provider"

type PujaItem = { id: number; name: string; category: string | null; unit: string; price: number | string; default_quantity: number | string }
type PujaPreset = { id: number; name: string; item_ids: number[] | string[] }
type PujaResponse = { request: { requestNumber: string; total: number; paymentMethod: "cod" | "upi" }; upiUri: string | null }

export default function PujaFardoPage() {
  const settings = useStoreSettings()
  const [activeCategory, setActiveCategory] = useState("All")
  const [activePreset, setActivePreset] = useState("")
  const [search, setSearch] = useState("")
  const [selected, setSelected] = useState<Record<number, boolean>>({})
  const [quantities, setQuantities] = useState<Record<number, number>>({})
  const [name, setName] = useState("")
  const [phone, setPhone] = useState("")
  const [paymentMethod, setPaymentMethod] = useState<"cod" | "upi">(settings.codEnabled ? "cod" : "upi")
  const [request, setRequest] = useState<PujaResponse | null>(null)
  const [utr, setUtr] = useState("")
  const [screenshot, setScreenshot] = useState<File | null>(null)
  const [paymentSubmitted, setPaymentSubmitted] = useState(false)
  const [errorMessage, setErrorMessage] = useState("")
  const [busy, setBusy] = useState(false)

  const { data: itemPayload, error: itemError, isLoading: itemsLoading } = useSWR<{ data: PujaItem[] }>(
    cmsApiBase ? "/public/puja-items" : null,
    (path: string) => cmsRequest<{ data: PujaItem[] }>(path),
  )
  const { data: presetPayload } = useSWR<{ data: PujaPreset[] }>(
    cmsApiBase ? "/public/puja-presets" : null,
    (path: string) => cmsRequest<{ data: PujaPreset[] }>(path),
  )
  const items = itemPayload?.data ?? []
  const presets = presetPayload?.data ?? []
  const categories = useMemo(() => ["All", ...Array.from(new Set(items.map((item) => item.category).filter((value): value is string => Boolean(value))))], [items])
  const preset = presets.find((entry) => entry.name === activePreset)
  const presetIds = useMemo(() => new Set((preset?.item_ids ?? []).map(Number)), [preset])
  const filteredItems = items.filter((item) => {
    const matchesSearch = item.name.toLowerCase().includes(search.trim().toLowerCase())
    const matchesCategory = activeCategory === "All" || item.category === activeCategory
    const matchesPreset = !activePreset || presetIds.has(item.id)
    return matchesSearch && matchesCategory && matchesPreset
  })
  const selectedItems = items.filter((item) => selected[item.id])
  const estimatedTotal = selectedItems.reduce((total, item) => {
    const quantity = Math.max(1, Math.min(1000, Math.floor(quantities[item.id] ?? Number(item.default_quantity) ?? 1)))
    return total + Number(item.price) * quantity
  }, 0)

  function applyPreset(name: string) {
    setActivePreset(name)
    const entry = presets.find((candidate) => candidate.name === name)
    if (!entry) return
    const ids = new Set(entry.item_ids.map(Number))
    setSelected((current) => Object.fromEntries(items.map((item) => [item.id, ids.has(item.id) || (current[item.id] && !entry.item_ids.length)])))
  }

  async function placeRequest(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const nativeEvent = event.nativeEvent as KeyboardEvent
    if (nativeEvent.isComposing || nativeEvent.keyCode === 229 || busy) return
    if (!cmsApiBase) return setErrorMessage("The store API has not been configured yet.")
    if (!selectedItems.length) return setErrorMessage("Select at least one Puja Fardo item.")
    setBusy(true)
    setErrorMessage("")
    try {
      const result = await cmsRequest<PujaResponse>("/puja-requests", {
        method: "POST",
        body: JSON.stringify({
          name: name.trim(),
          phone: phone.trim(),
          preset: activePreset || null,
          paymentMethod,
          items: selectedItems.map((item) => ({ id: item.id, quantity: Math.max(1, Math.min(1000, Math.floor(quantities[item.id] ?? Number(item.default_quantity) ?? 1))) })),
        }),
      })
      setRequest(result)
    } catch (cause) {
      setErrorMessage(cause instanceof Error ? cause.message : "The request could not be saved.")
    } finally {
      setBusy(false)
    }
  }

  async function submitPayment(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!request || busy) return
    const body = new FormData()
    body.set("orderNumber", request.request.requestNumber)
    body.set("utr", utr.trim())
    if (screenshot) body.set("screenshot", screenshot)
    setBusy(true)
    setErrorMessage("")
    try {
      await cmsRequest("/payments/submit", { method: "POST", body })
      setPaymentSubmitted(true)
    } catch (cause) {
      setErrorMessage(cause instanceof Error ? cause.message : "Payment details could not be submitted.")
    } finally {
      setBusy(false)
    }
  }

  if (request) {
    return (
      <main className="mx-auto w-full max-w-3xl px-4 py-12" aria-labelledby="puja-confirmation-title">
        <section className="rounded-2xl border bg-card p-6 text-card-foreground sm:p-8">
          <p className="text-sm text-muted-foreground">Puja Fardo reference</p>
          <h1 id="puja-confirmation-title" className="mt-2 break-all text-3xl font-semibold">{request.request.requestNumber}</h1>
          <p className="mt-4 text-lg">Total: <strong>{settings.currencySymbol}{Number(request.request.total).toFixed(2)}</strong></p>
          {request.request.paymentMethod === "cod" ? (
            <p className="mt-3 leading-relaxed">Your request has been saved. Payment is due on delivery.</p>
          ) : paymentSubmitted ? (
            <p role="status" className="mt-3 leading-relaxed">Payment details are submitted for manual verification. The request remains unpaid until verified.</p>
          ) : request.upiUri ? (
            <div className="mt-6 flex flex-col gap-6 sm:flex-row sm:items-start">
              <div className="w-fit rounded-lg border bg-background p-3"><QRCodeSVG value={request.upiUri} size={208} level="M" title="UPI payment QR code for Puja Fardo" /></div>
              <div className="flex-1">
                <h2 className="text-xl font-semibold">Pay with UPI</h2>
                <p className="mt-2 leading-relaxed text-muted-foreground">Scan the QR for this exact request amount. The payment remains unverified until reviewed by the store.</p>
                <form className="mt-5 flex flex-col gap-4" onSubmit={submitPayment}>
                  <label htmlFor="puja-utr" className="flex flex-col gap-2 text-sm font-medium">UPI transaction reference (UTR)<Input id="puja-utr" value={utr} onChange={(event) => setUtr(event.target.value)} minLength={6} maxLength={120} required autoComplete="off" /></label>
                  <label htmlFor="puja-screenshot" className="flex flex-col gap-2 text-sm font-medium">Payment screenshot (optional)<Input id="puja-screenshot" type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => setScreenshot(event.target.files?.[0] ?? null)} /></label>
                  <Button type="submit" disabled={busy || paymentSubmitted}>{busy ? "Submitting…" : "Submit payment details"}</Button>
                </form>
              </div>
            </div>
          ) : <p role="status" className="mt-3">UPI is not configured for this store yet.</p>}
          {errorMessage && <p role="alert" className="mt-4 text-sm text-destructive">{errorMessage}</p>}
          <Button className="mt-6" variant="outline" onClick={() => window.location.assign("/puja-fardo")}>Create another list</Button>
        </section>
      </main>
    )
  }

  return (
    <main className="mx-auto w-full max-w-5xl px-4 py-8 sm:py-12" aria-labelledby="puja-title">
      <div className="overflow-hidden rounded-2xl border bg-card text-card-foreground shadow-sm">
        <header className="bg-primary p-5 text-primary-foreground sm:p-7">
          <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div><p className="text-sm font-medium opacity-85">{settings.websiteName}</p><h1 id="puja-title" className="mt-1 text-2xl font-bold sm:text-3xl">Puja Fardo</h1></div>
            <div className="relative w-full sm:max-w-xs"><label className="sr-only" htmlFor="puja-search">Search Puja items</label><Input id="puja-search" placeholder="Search items…" value={search} onChange={(event) => setSearch(event.target.value)} className="bg-background text-foreground" /><Search aria-hidden="true" className="pointer-events-none absolute right-3 top-3 size-4 text-muted-foreground" /></div>
          </div>
        </header>

        <div className="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex gap-2 overflow-x-auto pb-1" role="group" aria-label="Filter items by category">
            {categories.map((category) => <Button key={category} size="sm" variant={category === activeCategory ? "default" : "outline"} onClick={() => setActiveCategory(category)}>{category}</Button>)}
          </div>
          {presets.length > 0 && <label className="flex items-center gap-2 text-sm"><span className="shrink-0">Preset</span><select className="h-9 min-w-36 rounded-md border border-input bg-background px-2" value={activePreset} onChange={(event) => applyPreset(event.target.value)}><option value="">Custom list</option>{presets.map((entry) => <option key={entry.id} value={entry.name}>{entry.name}</option>)}</select></label>}
        </div>

        {!cmsApiBase ? <p role="status" className="m-4 rounded-lg border p-4 text-sm text-muted-foreground">The store API is not configured for this environment.</p> : null}
        {itemsLoading ? <p className="p-8 text-center text-sm text-muted-foreground">Loading the current Puja Fardo items…</p> : itemError ? <p role="alert" className="p-8 text-center text-sm text-destructive">Could not load Puja Fardo items. Please try again later.</p> : null}
        {!itemsLoading && !itemError && cmsApiBase && items.length === 0 ? <p className="p-8 text-center text-sm text-muted-foreground">No Puja Fardo items are available yet.</p> : null}

        {items.length > 0 && <div className="divide-y">
          {filteredItems.map((item) => {
            const checked = Boolean(selected[item.id])
            const quantity = quantities[item.id] ?? Number(item.default_quantity) ?? 1
            return <div key={item.id} className="flex flex-wrap items-center justify-between gap-4 p-4 sm:px-6">
              <label className="flex min-w-0 flex-1 cursor-pointer items-center gap-3">
                <input type="checkbox" checked={checked} onChange={(event) => setSelected((current) => ({ ...current, [item.id]: event.target.checked }))} className="size-4 accent-primary" />
                <span className="min-w-0"><span className="block font-semibold">{item.name}</span><span className="text-sm text-muted-foreground">{item.category || "Puja item"} · {settings.currencySymbol}{Number(item.price).toFixed(2)} / {item.unit}</span></span>
              </label>
              <div className="flex items-center gap-3">
                {checked && <label className="flex items-center gap-2 text-sm"><span className="sr-only">Quantity for {item.name}</span><Input aria-label={`Quantity for ${item.name}`} type="number" min={1} max={1000} step={1} className="w-24" value={quantity} onChange={(event) => setQuantities((current) => ({ ...current, [item.id]: Math.max(1, Math.min(1000, Math.floor(Number(event.target.value) || 1)))}))} /></label>}
                <span className="min-w-24 text-right font-semibold">{settings.currencySymbol}{(Number(item.price) * quantity).toFixed(2)}</span>
              </div>
            </div>
          })}
          {filteredItems.length === 0 && <p className="p-8 text-center text-sm text-muted-foreground">No items match your filters.</p>}
        </div>}

        <form onSubmit={placeRequest} className="flex flex-col gap-5 border-t bg-muted/30 p-4 sm:p-6">
          <div className="flex items-end justify-between gap-4"><p className="text-sm text-muted-foreground">{selectedItems.length} selected items</p><p className="text-xl font-bold">Estimated total: {settings.currencySymbol}{estimatedTotal.toFixed(2)}</p></div>
          <div className="grid gap-4 sm:grid-cols-2">
            <label htmlFor="customer-name" className="flex flex-col gap-2 text-sm font-medium">Your name<Input id="customer-name" value={name} onChange={(event) => setName(event.target.value)} maxLength={160} autoComplete="name" required /></label>
            <label htmlFor="customer-phone" className="flex flex-col gap-2 text-sm font-medium">Phone number<Input id="customer-phone" type="tel" value={phone} onChange={(event) => setPhone(event.target.value)} maxLength={30} autoComplete="tel" required /></label>
          </div>
          <fieldset className="flex flex-col gap-3"><legend className="mb-2 font-semibold">Payment method</legend>{settings.codEnabled && <label className="flex items-center gap-2 text-sm"><input type="radio" name="puja-payment" value="cod" checked={paymentMethod === "cod"} onChange={() => setPaymentMethod("cod")} /> Cash on delivery</label>}{settings.upiEnabled && <label className="flex items-center gap-2 text-sm"><input type="radio" name="puja-payment" value="upi" checked={paymentMethod === "upi"} onChange={() => setPaymentMethod("upi")} /> UPI QR payment</label>}</fieldset>
          {errorMessage && <p role="alert" className="text-sm text-destructive">{errorMessage}</p>}
          <Button type="submit" disabled={busy || !selectedItems.length || !cmsApiBase || (!settings.codEnabled && !settings.upiEnabled)}><Send data-icon="inline-start" />{busy ? "Saving request…" : "Save Puja Fardo request"}</Button>
          <p className="text-xs leading-relaxed text-muted-foreground">Item prices and the final total are verified by the store server when you submit.</p>
        </form>
      </div>
    </main>
  )
}
