"use client"

import Link from "next/link"
import Image from "next/image";
import { useState } from "react"
import { Menu, X, Search, Phone, ChevronDown } from "lucide-react"
import { Button } from "@/components/ui/button"
import { siteConfig } from "@/lib/config"
import type { NavigationItem } from "@/lib/store-api"

const fallbackLinks: NavigationItem[] = [
  { id: -1, url: "/", label: "HOME", sortOrder: 0, children: [] },
  { id: -2, url: "/products", label: "All PRODUCTS", sortOrder: 1, children: [] },
  { id: -3, url: "/puja-fardo", label: "PUJA FARDO", sortOrder: 2, children: [] },
]

function NavigationLink({
  item,
  className,
  onClick,
}: {
  item: NavigationItem
  className: string
  onClick?: () => void
}) {
  if (/^https?:\/\//i.test(item.url)) {
    return <a href={item.url} target="_blank" rel="noopener noreferrer" className={className} onClick={onClick}>{item.label}</a>
  }
  return <Link href={item.url} className={className} onClick={onClick}>{item.label}</Link>
}

export function SiteHeader({ items }: { items: NavigationItem[] | null }) {
  const [mobileOpen, setMobileOpen] = useState(false)
  const [expandedMobileItem, setExpandedMobileItem] = useState<number | null>(null)
  const [expandedDesktopItem, setExpandedDesktopItem] = useState<number | null>(null)
  const navLinks = items ?? fallbackLinks

  return (
    <header className="sticky top-0 z-50 border-b border-border bg-background/95 backdrop-blur supports-[backdrop-filter]:bg-background/80">
      {/* Top bar */}
      <div className=" text-secondary-foreground">
       <div className="bg-secondary mx-auto flex max-w-3xl items-center justify-between px-4 py-3 text-xs sm:text-sm rounded-b-2xl">
          <span>Free Shipping on orders above Rs 999</span>
          <a
            href={`https://wa.me/${siteConfig.whatsapp}`}
            target="_blank"
            rel="noopener noreferrer"
            className="flex items-center gap-1.5 font-medium hover:underline"
          >
            <Phone className="h-3 w-3" />
            <span className="sr-only sm:not-sr-only">WhatsApp:</span> +91 86738 24619
          </a>
        </div>
      </div>

      {/* Main nav */}
      <div className="mx-auto flex max-w-[1440px] items-center justify-between gap-4 px-6 py-6">
        <Link href="/" className="flex items-center gap-2">
     
          <div className="flex flex-col leading-tight">
           <Image 
  src="/brand.webp"          
  alt={siteConfig.name} 
  width={250}               
  height={63} 
  className="object-contain"
/>

           
          </div>
        </Link>

        {/* Desktop nav */}
        <nav className="hidden items-center gap-1 lg:flex" aria-label="Main navigation">
          <ul className="flex list-none items-center gap-1 p-0">
            {navLinks.map((item) => {
              const children = item.children ?? []
              const isExpanded = expandedDesktopItem === item.id
              return (
                <li
                  key={item.id}
                  className="relative"
                  onMouseEnter={() => children.length > 0 && setExpandedDesktopItem(item.id)}
                  onMouseLeave={() => setExpandedDesktopItem(null)}
                  onFocus={() => children.length > 0 && setExpandedDesktopItem(item.id)}
                  onBlur={(event) => {
                    if (!event.currentTarget.contains(event.relatedTarget as Node | null)) {
                      setExpandedDesktopItem(null)
                    }
                  }}
                >
                  <div className="flex items-center">
                    <NavigationLink
                      item={item}
                      className="rounded-md px-3 py-2 text-sm font-medium text-foreground transition-colors hover:bg-muted hover:text-primary"
                    />
                    {children.length > 0 && (
                      <button
                        type="button"
                        aria-label={`Show ${item.label} submenu`}
                        aria-haspopup="true"
                        aria-expanded={isExpanded}
                        className="rounded-md p-2 text-foreground hover:bg-muted hover:text-primary"
                        onClick={() => setExpandedDesktopItem(item.id)}
                      >
                        <ChevronDown className="h-4 w-4" />
                      </button>
                    )}
                  </div>
                  {children.length > 0 && isExpanded && (
                    <ul className="absolute left-0 top-full z-50 min-w-48 list-none rounded-md border border-border bg-background p-1 shadow-lg">
                      {children.map((child) => (
                        <li key={child.id}>
                          <NavigationLink
                            item={child}
                            className="block rounded px-3 py-2 text-sm text-foreground hover:bg-muted hover:text-primary"
                            onClick={() => setExpandedDesktopItem(null)}
                          />
                        </li>
                      ))}
                    </ul>
                  )}
                </li>
              )
            })}
          </ul>
        </nav>

        <div className="flex items-center gap-2">
          <Link href="/search" aria-label="Search products">
            <Button variant="ghost" size="icon" className="text-foreground">
              <Search className="h-5 w-5" />
            </Button>
          </Link>
          <a
            href={`https://wa.me/${siteConfig.whatsapp}`}
            target="_blank"
            rel="noopener noreferrer"
            className="hidden sm:inline-flex"
          >
            <Button className="bg-[#ed701d] text-[#fff] hover:bg-[#772237] gap-2">
              <Phone className="h-4 w-4" />
              Order Now
            </Button>
          </a>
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
          <ul className="flex list-none flex-col gap-1 p-0">
            {navLinks.map((item) => {
              const children = item.children ?? []
              const isExpanded = expandedMobileItem === item.id
              return (
                <li key={item.id}>
                  <div className="flex items-center">
                    <NavigationLink
                      item={item}
                      className="flex-1 rounded-md px-3 py-2.5 text-sm font-medium text-foreground hover:bg-muted hover:text-primary"
                      onClick={() => setMobileOpen(false)}
                    />
                    {children.length > 0 && (
                      <button
                        type="button"
                        aria-label={`Toggle ${item.label} submenu`}
                        aria-expanded={isExpanded}
                        className="rounded-md p-2 text-foreground hover:bg-muted"
                        onClick={() => setExpandedMobileItem(isExpanded ? null : item.id)}
                      >
                        <ChevronDown className={`h-4 w-4 transition-transform ${isExpanded ? "rotate-180" : ""}`} />
                      </button>
                    )}
                  </div>
                  {children.length > 0 && isExpanded && (
                    <ul className="ml-4 list-none border-l border-border py-1 pl-3">
                      {children.map((child) => (
                        <li key={child.id}>
                          <NavigationLink
                            item={child}
                            className="block rounded-md px-3 py-2 text-sm text-foreground hover:bg-muted hover:text-primary"
                            onClick={() => setMobileOpen(false)}
                          />
                        </li>
                      ))}
                    </ul>
                  )}
                </li>
              )
            })}
          </ul>
          <div className="mt-2">
            <a
              href={`https://wa.me/${siteConfig.whatsapp}`}
              target="_blank"
              rel="noopener noreferrer"
              className="mt-2"
            >
              <Button className="w-full bg-[#25D366] text-[#fff] hover:bg-[#1da851] gap-2">
                <Phone className="h-4 w-4" />
                WhatsApp Order
              </Button>
            </a>
          </div>
        </nav>
      )}
    </header>
  )
}
