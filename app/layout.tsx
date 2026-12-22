import type { Metadata, Viewport } from "next"
import { Noto_Sans, Noto_Serif_Devanagari } from "next/font/google"
import { SiteHeader } from "@/components/site-header"
import { SiteFooter } from "@/components/site-footer"
import { StoreSettingsProvider } from "@/components/store-settings-provider"
import { getStoreSettings } from "@/lib/store-settings"
import "./globals.css"

const notoSans = Noto_Sans({ subsets: ["latin", "devanagari"], variable: "--font-noto-sans" })
const notoSerif = Noto_Serif_Devanagari({ subsets: ["devanagari", "latin"], variable: "--font-noto-serif", weight: ["400", "700"] })

export async function generateMetadata(): Promise<Metadata> {
  const settings = await getStoreSettings()
  const canonical = new URL(settings.websiteUrl)
  return {
    metadataBase: canonical,
    title: { default: settings.seoTitle || settings.websiteName, template: `%s | ${settings.websiteName}` },
    description: settings.seoDescription || settings.description,
    keywords: [settings.websiteName, "Laddu Gopal dresses", "Kanha ji vastra", "Thakur ji poshaks"],
    robots: { index: settings.robots.index, follow: settings.robots.follow, googleBot: { index: settings.robots.index, follow: settings.robots.follow, "max-image-preview": "large", "max-snippet": -1 } },
    openGraph: { title: settings.seoTitle || settings.websiteName, description: settings.seoDescription || settings.description, siteName: settings.websiteName, images: settings.logoUrl ? [{ url: settings.logoUrl, alt: settings.websiteName }] : [], locale: "en_IN", type: "website" },
    icons: settings.faviconUrl ? { icon: settings.faviconUrl } : undefined,
  }
}

export async function generateViewport(): Promise<Viewport> {
  const settings = await getStoreSettings()
  return { themeColor: settings.colors.primary || "#d97706", width: "device-width", initialScale: 1 }
}

function hexToHslChannels(value: string | undefined): string | undefined {
  if (!value) return undefined
  const hex = value.trim().match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i)?.[1]
  if (!hex) return undefined
  const full = hex.length === 3 ? [...hex].map((part) => part + part).join("") : hex
  const [r, g, b] = [0, 2, 4].map((offset) => parseInt(full.slice(offset, offset + 2), 16) / 255)
  const max = Math.max(r, g, b), min = Math.min(r, g, b)
  const delta = max - min
  let h = 0, s = 0
  const l = (max + min) / 2
  if (delta) {
    s = delta / (1 - Math.abs(2 * l - 1))
    if (max === r) h = ((g - b) / delta) % 6
    else if (max === g) h = (b - r) / delta + 2
    else h = (r - g) / delta + 4
    h *= 60
  }
  return `${Math.round((h + 360) % 360)} ${Math.round(s * 100)}% ${Math.round(l * 100)}%`
}

export default async function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  const settings = await getStoreSettings()
  const cssVariables = {
    ...(hexToHslChannels(settings.colors.primary) ? { "--primary": hexToHslChannels(settings.colors.primary) } : {}),
    ...(hexToHslChannels(settings.colors.secondary) ? { "--secondary": hexToHslChannels(settings.colors.secondary) } : {}),
    ...(hexToHslChannels(settings.colors.accent) ? { "--accent": hexToHslChannels(settings.colors.accent) } : {}),
    ...(hexToHslChannels(settings.colors.background) ? { "--background": hexToHslChannels(settings.colors.background) } : {}),
    ...(hexToHslChannels(settings.colors.foreground) ? { "--foreground": hexToHslChannels(settings.colors.foreground) } : {}),
    "--font-sans": settings.fonts.body === "serif" ? "var(--font-noto-serif)" : "var(--font-noto-sans)",
    "--font-serif": settings.fonts.heading === "sans" ? "var(--font-noto-sans)" : "var(--font-noto-serif)",
    "--radius": `${settings.buttons.radius}rem`,
    "--body-line-height": settings.typography.bodyLineHeight,
  } as React.CSSProperties
  return (
    <html lang="en" className={`${notoSans.variable} ${notoSerif.variable} bg-background`}>
      <body className="font-sans antialiased min-h-screen flex flex-col" style={cssVariables}>
        <StoreSettingsProvider settings={settings}>
          <SiteHeader />
          <main className="flex-grow">{children}</main>
          <SiteFooter />
        </StoreSettingsProvider>
      </body>
    </html>
  )
}
