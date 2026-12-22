import { siteConfig } from "@/lib/config"

export type StoreSettings = {
  brandName: string
  websiteName: string
  websiteUrl: string
  description: string
  currencySymbol: string
  seoTitle: string
  seoDescription: string
  robots: { index: boolean; follow: boolean }
  logoUrl: string
  faviconUrl: string
  whatsappNumber: string
  phoneNumber: string
  email: string
  businessAddress: string
  businessHours: string
  supportMessage: string
  announcement: string
  hero: { title: string; subtitle: string; imageUrl: string; buttonLabel: string; buttonHref: string }
  shippingFlatRate: number
  shippingFreeThreshold: number | null
  codEnabled: boolean
  upiEnabled: boolean
  upiId: string
  upiAccountName: string
  upiInstructions: string
  navigation: { label: string; href: string }[]
  footer: { tagline: string; copyrightText: string; legalLinks: { label: string; href: string }[]; customLinks: { label: string; href: string }[] }
  socialLinks: Record<string, string>
  colors: Record<string, string>
  fonts: { body: "sans" | "serif"; heading: "sans" | "serif" }
  typography: { bodyLineHeight: number }
  buttons: { radius: number }
}

export const defaultStoreSettings: StoreSettings = {
  brandName: "Rudraanjali Store",
  websiteName: "Rudraanjali Store",
  websiteUrl: "https://rudranjalistore.vercel.app",
  description: "Premium handcrafted dresses and accessories for Laddu Gopal.",
  currencySymbol: "₹",
  seoTitle: "Rudraanjali Store - Premium Laddu Gopal Dresses & Accessories",
  seoDescription: "Shop handcrafted dresses and accessories for Laddu Gopal at Rudraanjali Store.",
  robots: { index: true, follow: true },
  logoUrl: "",
  faviconUrl: "",
  whatsappNumber: "",
  phoneNumber: "",
  email: "",
  businessAddress: "",
  businessHours: "",
  supportMessage: "",
  announcement: "",
  hero: { title: "", subtitle: "", imageUrl: "", buttonLabel: "", buttonHref: "/products" },
  shippingFlatRate: 0,
  shippingFreeThreshold: null,
  codEnabled: true,
  upiEnabled: false,
  upiId: "",
  upiAccountName: "",
  upiInstructions: "",
  navigation: [
    { label: "Home", href: "/" },
    { label: "Products", href: "/products" },
    { label: "Puja Fardo", href: "/puja-fardo" },
  ],
  footer: { tagline: "", copyrightText: "", legalLinks: [], customLinks: [] },
  socialLinks: {},
  colors: {},
  fonts: { body: "sans", heading: "serif" },
  typography: { bodyLineHeight: 1.5 },
  buttons: { radius: 0.5 },
}

const apiBase = (process.env.CMS_API_URL || process.env.NEXT_PUBLIC_CMS_API_URL || "").replace(/\/$/, "")

function asRecord(value: unknown): Record<string, unknown> {
  return value && typeof value === "object" && !Array.isArray(value) ? value as Record<string, unknown> : {}
}

function asString(value: unknown, fallback: string): string {
  return typeof value === "string" ? value : fallback
}

function safeUrl(value: unknown, fallback = ""): string {
  if (typeof value !== "string" || value.length > 2048) return fallback
  if (value.startsWith("/") && !value.startsWith("//") && !value.includes("\\")) return value
  try {
    const parsed = new URL(value)
    return parsed.protocol === "https:" || parsed.protocol === "http:" ? parsed.toString() : fallback
  } catch { return fallback }
}

export function mapStoreSettings(raw: Record<string, unknown>): StoreSettings {
  const settings = { ...defaultStoreSettings }
  settings.brandName = asString(raw.brand_name, settings.brandName)
  settings.websiteName = asString(raw.website_name, settings.websiteName).slice(0, 120)
  settings.websiteUrl = safeUrl(raw.website_url, settings.websiteUrl)
  settings.description = asString(raw.website_description, settings.description).slice(0, 1000)
  settings.currencySymbol = asString(raw.currency_symbol, settings.currencySymbol).slice(0, 8)
  settings.whatsappNumber = asString(raw.whatsapp_number, "")
  settings.phoneNumber = asString(raw.phone_number, "")
  settings.email = asString(raw.email, "")
  settings.businessAddress = asString(raw.business_address, "")
  settings.businessHours = asString(raw.business_hours, "").slice(0, 500)
  settings.supportMessage = asString(raw.support_message, "").slice(0, 1000)
  settings.announcement = asString(raw.announcement_bar, "").slice(0, 300)
  settings.logoUrl = safeUrl(raw.logo_url)
  settings.faviconUrl = safeUrl(raw.favicon_url)
  const hero = asRecord(raw.hero)
  settings.hero = {
    title: asString(hero.title, "").slice(0, 160),
    subtitle: asString(hero.subtitle, "").slice(0, 500),
    imageUrl: safeUrl(hero.image_url),
    buttonLabel: asString(hero.button_label, "").slice(0, 60),
    buttonHref: safeUrl(hero.button_href, "/products"),
  }
  settings.upiId = asString(raw.upi_id, "")
  settings.upiAccountName = asString(raw.upi_account_name, "")
  settings.upiInstructions = asString(raw.upi_instructions, "")
  settings.codEnabled = raw.cod_enabled !== false && raw.cod_enabled !== 0
  settings.upiEnabled = raw.online_payment_enabled === true || raw.online_payment_enabled === 1
  const flatRate = Number(raw.shipping_flat_rate ?? 0)
  settings.shippingFlatRate = Number.isFinite(flatRate) && flatRate >= 0 ? flatRate : 0
  const freeThreshold = raw.shipping_free_threshold == null ? null : Number(raw.shipping_free_threshold)
  settings.shippingFreeThreshold = freeThreshold === null ? null : Number.isFinite(freeThreshold) && freeThreshold >= 0 ? freeThreshold : null
  const seo = asRecord(raw.seo_defaults)
  settings.seoTitle = asString(seo.title, settings.seoTitle)
  settings.seoDescription = asString(seo.description, settings.description)
  const robots = asRecord(raw.seo_robots)
  settings.robots = { index: robots.index !== false, follow: robots.follow !== false }
  const header = asRecord(raw.header)
  const navigation = Array.isArray(header.items) ? header.items : raw.navigation_menus
  if (Array.isArray(navigation)) {
    const items = navigation.flatMap((item) => {
      if (!item || typeof item !== "object") return []
      const entry = item as Record<string, unknown>
      const href = safeUrl(entry.href)
      return typeof entry.label === "string" && entry.label.length <= 80 && href ? [{ label: entry.label, href }] : []
    })
    if (items.length) settings.navigation = items
  }
  const footer = asRecord(raw.footer)
  const footerLinks = (value: unknown) => Array.isArray(value) ? value.flatMap((item) => {
    if (!item || typeof item !== "object") return []
    const entry = item as Record<string, unknown>
    const href = safeUrl(entry.href)
    return typeof entry.label === "string" && entry.label.length <= 80 && href ? [{ label: entry.label, href }] : []
  }) : []
  settings.footer = {
    tagline: asString(footer.tagline, "").slice(0, 1000),
    copyrightText: asString(footer.copyrightText, "").slice(0, 200),
    legalLinks: footerLinks(footer.legalLinks),
    customLinks: footerLinks(footer.customLinks),
  }
  settings.socialLinks = Object.fromEntries(Object.entries(asRecord(raw.social_links)).flatMap(([name, value]) => {
    const url = safeUrl(value)
    return /^[a-z0-9_-]{1,40}$/i.test(name) && /^https:\/\//i.test(url) ? [[name, url]] : []
  }))
  settings.colors = Object.fromEntries(Object.entries(asRecord(raw.colors)).filter(([, value]) => typeof value === "string" && /^#[0-9a-f]{3}([0-9a-f]{3})?$/i.test(value))) as Record<string, string>
  const fonts = asRecord(raw.fonts)
  settings.fonts = { body: fonts.body === "serif" ? "serif" : "sans", heading: fonts.heading === "sans" ? "sans" : "serif" }
  const typography = asRecord(raw.typography)
  const bodyLineHeight = Number(typography.bodyLineHeight ?? 1.5)
  settings.typography = { bodyLineHeight: Number.isFinite(bodyLineHeight) ? Math.max(1.4, Math.min(1.6, bodyLineHeight)) : 1.5 }
  const buttons = asRecord(raw.buttons)
  const radius = Number(buttons.radius ?? 0.5)
  settings.buttons = { radius: Number.isFinite(radius) ? Math.max(0.25, Math.min(2, radius)) : 0.5 }
  return settings
}

export async function getStoreSettings(): Promise<StoreSettings> {
  if (!apiBase) return { ...defaultStoreSettings, brandName: "Rudranjali Store", websiteName: "Rudranjali Store", websiteUrl: siteConfig.url || defaultStoreSettings.websiteUrl }
  try {
    const response = await fetch(`${apiBase}/public/settings`, { next: { revalidate: 60, tags: ["store-settings"] } })
    if (!response.ok) throw new Error(`Settings API returned ${response.status}`)
    const payload = await response.json() as { data?: Record<string, unknown> }
    return mapStoreSettings(payload.data || {})
  } catch (error) {
    console.error("Store settings API unavailable", error)
    return defaultStoreSettings
  }
}
