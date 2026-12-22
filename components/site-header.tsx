"use client"

import Link from "next/link"
import Image from "next/image";
import { useState } from "react"
import { Menu, X, Search, Phone } from "lucide-react"
import { Button } from "@/components/ui/button"
import { useStoreSettings } from "@/components/store-settings-provider"

export function SiteHeader() {
  const [mobileOpen, setMobileOpen] = useState(false)
  const settings = useStoreSettings()
  const navLinks = settings.navigation
  const whatsappNumber = settings.whatsappNumber.replace(/\D/g, "")
  const whatsappUrl = whatsappNumber.length >= 8 && whatsappNumber.length <= 15 ? `https://wa.me/${whatsappNumber}` : null

  return (
    <header className="sticky top-0 z-50 border-b border-border bg-background/95 backdrop-blur supports-[backdrop-filter]:bg-background/80">
      {/* Top bar */}
      <div className=" text-secondary-foreground">
       <div className="bg-secondary mx-auto flex max-w-3xl items-center justify-between px-4 py-3 text-xs sm:text-sm rounded-b-2xl">
          <span>{settings.shippingFreeThreshold !== null ? `Free shipping on orders above ${settings.currencySymbol}${settings.shippingFreeThreshold}` : "Shipping calculated at checkout"}</span>
          {whatsappUrl ? (
            <a href={whatsappUrl} target="_blank" rel="noopener noreferrer" className="flex items-center gap-1.5 font-medium hover:underline">
              <Phone className="h-3 w-3" />
              <span className="sr-only sm:not-sr-only">WhatsApp:</span> {settings.whatsappNumber}
            </a>
          ) : settings.phoneNumber ? (
            <a href={`tel:${settings.phoneNumber}`} className="flex items-center gap-1.5 font-medium hover:underline"><Phone className="h-3 w-3" />{settings.phoneNumber}</a>
          ) : null}
        </div>
      </div>

      {/* Main nav */}
      <div className="mx-auto flex max-w-[1440px] items-center justify-between gap-4 px-6 py-6">
        <Link href="/" className="flex items-center gap-2">
     
          <div className="flex flex-col leading-tight">
           <Image
            src={settings.logoUrl || "/brand.webp"}
            alt={settings.brandName}
            width={250}
            height={63}
            className="object-contain"
            unoptimized={Boolean(settings.logoUrl)}
          />

           
          </div>
        </Link>

        {/* Desktop nav */}
        <nav className="hidden items-center gap-1 lg:flex" aria-label="Main navigation">
          {navLinks.map((link) => (
            <Link
              key={link.href}
              href={link.href}
              className="rounded-md px-3 py-2 text-sm font-medium text-foreground transition-colors hover:bg-muted hover:text-primary"
            >
              {link.label}
            </Link>
          ))}
        </nav>

        <div className="flex items-center gap-2">
          <Link href="/search" aria-label="Search products">
            <Button variant="ghost" size="icon" className="text-foreground">
              <Search className="h-5 w-5" />
            </Button>
          </Link>
          {whatsappUrl && <a href={whatsappUrl} target="_blank" rel="noopener noreferrer" className="hidden sm:inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-primary-foreground hover:bg-primary/90">
            <Phone className="h-4 w-4" />Order Now
          </a>}
          <Button
            variant="ghost"
            size="icon"
            className="lg:hidden text-foreground"
            onClick={() => setMobileOpen(!mobileOpen)}
            aria-label="Toggle menu"
          >
            {mobileOpen ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
          </Button>
        </div>
      </div>

      {/* Mobile nav */}
      {mobileOpen && (
        <nav className="border-t border-border bg-background px-4 py-4 lg:hidden" aria-label="Mobile navigation">
          <div className="flex flex-col gap-1">
            {navLinks.map((link) => (
              <Link
                key={link.href}
                href={link.href}
                className="rounded-md px-3 py-2.5 text-sm font-medium text-foreground hover:bg-muted hover:text-primary"
                onClick={() => setMobileOpen(false)}
              >
                {link.label}
              </Link>
            ))}
              {whatsappUrl && <a href={whatsappUrl} target="_blank" rel="noopener noreferrer" className="mt-2 flex items-center justify-center gap-2 rounded-md bg-primary px-4 py-3 text-primary-foreground">
                <Phone className="h-4 w-4" />WhatsApp Order
              </a>}

          </div>
        </nav>
      )}
    </header>
  )
}
