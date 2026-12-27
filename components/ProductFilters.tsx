"use client"

import { useCallback, useEffect, useMemo, useState, useTransition } from "react"
import { usePathname, useRouter, useSearchParams } from "next/navigation"
import { ChevronDown, Filter, Search, Star, X } from "lucide-react"
import { Input } from "@/components/ui/input"
import type { Product } from "@/lib/types"

const filterKeys = ["q", "material", "thakur", "price", "rating"]

export function ProductFilters({ products }: { products: Product[] }) {
  const router = useRouter()
  const pathname = usePathname()
  const searchParams = useSearchParams()
  const queryString = searchParams.toString()
  const currentSearch = searchParams.get("q") || ""
  const [searchTerm, setSearchTerm] = useState(currentSearch)
  const [isOpen, setIsOpen] = useState(false)
  const [isPending, startTransition] = useTransition()

  const materials = useMemo(
    () => [...new Set(products.map((product) => product.material?.trim()).filter((value): value is string => Boolean(value)))].sort(),
    [products],
  )
  const thakurs = useMemo(
    () => [...new Set(products.map((product) => product.thakur_type?.trim()).filter((value): value is string => Boolean(value)))].sort(),
    [products],
  )
  const prices = useMemo(
    () => [...new Set(products.map((product) => product.salePrice || product.price).filter((value) => Number.isFinite(value) && value > 0))].sort((a, b) => a - b),
    [products],
  )

  const updateFilter = useCallback((key: string, value: string) => {
    const params = new URLSearchParams(queryString)
    if (value) params.set(key, value)
    else params.delete(key)
    const query = params.toString()
    startTransition(() => router.push(query ? `${pathname}?${query}` : pathname, { scroll: false }))
  }, [pathname, queryString, router])

  useEffect(() => {
    setSearchTerm(currentSearch)
  }, [currentSearch])

  useEffect(() => {
    if (searchTerm.trim() === currentSearch) return
    const timer = setTimeout(() => updateFilter("q", searchTerm.trim()), 350)
    return () => clearTimeout(timer)
  }, [currentSearch, searchTerm, updateFilter])

  const activeCount = filterKeys.filter((key) => searchParams.has(key)).length
  const clearFilters = () => {
    const params = new URLSearchParams(queryString)
    filterKeys.forEach((key) => params.delete(key))
    const query = params.toString()
    startTransition(() => router.push(query ? `${pathname}?${query}` : pathname, { scroll: false }))
    setSearchTerm("")
  }

  const selected = (key: string) => searchParams.get(key) || ""
  const optionClass = (active: boolean) => `flex min-h-10 items-center gap-2 rounded-xl border px-3 py-2 text-sm transition-colors ${
    active
      ? "border-[#772237] bg-[#772237]/5 font-semibold text-[#772237]"
      : "border-gray-100 bg-white text-gray-600 hover:border-[#772237]/40 hover:text-[#772237]"
  }`

  return (
    <div className={`transition-opacity ${isPending ? "opacity-60" : "opacity-100"}`}>
      <button
        type="button"
        className="flex w-full items-center justify-between rounded-2xl border border-gray-200 bg-white px-4 py-3 font-semibold text-[#772237] shadow-sm md:hidden"
        aria-expanded={isOpen}
        onClick={() => setIsOpen((open) => !open)}
      >
        <span className="flex items-center gap-2">
          <Filter className="h-4 w-4" />
          Filters
          {activeCount > 0 && <span className="rounded-full bg-[#772237] px-2 py-0.5 text-xs text-white">{activeCount}</span>}
        </span>
        <ChevronDown className={`h-5 w-5 transition-transform ${isOpen ? "rotate-180" : ""}`} />
      </button>

      <div className={`${isOpen ? "mt-3 block" : "hidden"} space-y-4 md:mt-0 md:block`}>
        <section className="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
          <h2 className="mb-3 text-xs font-bold uppercase tracking-wider text-gray-500">Search products</h2>
          <div className="relative">
            <Input
              value={searchTerm}
              onChange={(event) => setSearchTerm(event.target.value)}
              placeholder="Search the collection"
              className="rounded-xl border-gray-200 py-5 pl-10"
              aria-label="Search products"
            />
            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
          </div>
        </section>

        {thakurs.length > 0 && (
          <section className="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
            <h2 className="mb-3 text-xs font-bold uppercase tracking-wider text-gray-500">Dress for</h2>
            <div className="flex flex-wrap gap-2">
              {thakurs.map((thakur) => (
                <button key={thakur} type="button" className={optionClass(selected("thakur") === thakur.toLowerCase())}
                  onClick={() => updateFilter("thakur", selected("thakur") === thakur.toLowerCase() ? "" : thakur.toLowerCase())}>
                  {thakur}
                </button>
              ))}
            </div>
          </section>
        )}

        {prices.length > 0 && (
          <section className="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
            <h2 className="mb-3 text-xs font-bold uppercase tracking-wider text-gray-500">Price</h2>
            <div className="grid grid-cols-2 gap-2">
              {prices.map((price) => {
                const value = String(price)
                return (
                  <button key={value} type="button" className={optionClass(selected("price") === value)}
                    onClick={() => updateFilter("price", selected("price") === value ? "" : value)}>
                    ₹{price.toLocaleString("en-IN")}
                  </button>
                )
              })}
            </div>
          </section>
        )}

        {materials.length > 0 && (
          <section className="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
            <h2 className="mb-3 text-xs font-bold uppercase tracking-wider text-gray-500">Material</h2>
            <div className="flex flex-wrap gap-2">
              {materials.map((material) => (
                <button key={material} type="button" className={optionClass(selected("material") === material.toLowerCase())}
                  onClick={() => updateFilter("material", selected("material") === material.toLowerCase() ? "" : material.toLowerCase())}>
                  {material}
                </button>
              ))}
            </div>
          </section>
        )}

        <section className="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
          <h2 className="mb-3 text-xs font-bold uppercase tracking-wider text-gray-500">Customer rating</h2>
          <div className="space-y-2">
            {[5, 4, 3].map((rating) => (
              <button key={rating} type="button"
                onClick={() => updateFilter("rating", selected("rating") === String(rating) ? "" : String(rating))}
                className={`flex w-full items-center justify-between rounded-xl px-2 py-2 text-sm transition-colors ${
                  selected("rating") === String(rating) ? "bg-[#772237]/5 font-semibold text-[#772237]" : "text-gray-600 hover:bg-gray-50"
                }`}>
                <span className="flex items-center gap-2">
                  <span className="flex">
                    {Array.from({ length: 5 }, (_, index) => (
                      <Star key={index} className={`h-3.5 w-3.5 ${index < rating ? "fill-[#ed701d] text-[#ed701d]" : "fill-gray-200 text-gray-200"}`} />
                    ))}
                  </span>
                  {rating}+ stars
                </span>
              </button>
            ))}
          </div>
        </section>

        {activeCount > 0 && (
          <button type="button" onClick={clearFilters} className="flex w-full items-center justify-center gap-2 rounded-xl py-2 text-sm font-semibold text-[#772237] hover:bg-[#772237]/5">
            <X className="h-4 w-4" /> Clear filters
          </button>
        )}
      </div>
    </div>
  )
}
