import type { Metadata, Viewport } from "next"
import type { CSSProperties } from "react"
import { Noto_Sans, Noto_Serif_Devanagari } from "next/font/google"
import { SiteHeader } from "@/components/site-header"
import { SiteFooter } from "@/components/site-footer"
import { OfferPopup } from "@/components/offer-popup"
import { getAppearanceSettings, getNavigationMenu, getOfferPopupSettings } from "@/lib/store-api"
import "./globals.css"

const notoSans = Noto_Sans({ subsets: ["latin", "devanagari"], variable: "--font-noto-sans" })
const notoSerif = Noto_Serif_Devanagari({ subsets: ["devanagari", "latin"], variable: "--font-noto-serif", weight: ["400", "700"] })

export const metadata: Metadata = {
  metadataBase: new URL("https://rudranjalistore.vercel.app"), // আপনার মেইন ডোমেইন
  title: {
    default: "Rudraanjali Store - Premium Laddu Gopal Dresses & Accessories",
    template: "%s | Rudraanjali Store",
  },
  description:
    "Shop premium handcrafted dresses, accessories, singhasan & shringar for Laddu Gopal at Rudraanjali Store. Beautiful vastra collection with WhatsApp ordering. Free shipping available across India.",
  keywords: [
    "Rudraanjali Store",
    "Laddu Gopal dress online",
    "Kanha ji vastra collection",
    "Thakur ji poshaks",
    "Laddu Gopal accessories West Bengal",
    "handmade Gopal ji dress",
    "singhasan for thakurji",
    "shringar set for kanha ji",
    "Laddu Gopal winter wear",
    "WhatsApp shopping for Laddu Gopal",
  ],
  // Search Engine-কে ইনডেক্স করতে সাহায্য করবে
  robots: {
    index: true,
    follow: true,
    googleBot: {
      index: true,
      follow: true,
      'max-video-preview': -1,
      'max-image-preview': 'large',
      'max-snippet': -1,
    },
  },
  // ডুপ্লিকেট কন্টেন্ট সমস্যা এড়াতে
  alternates: {
    canonical: "https://rudranjalistore.vercel.app",
  },
  openGraph: {
    title: "Rudraanjali Store - Premium Laddu Gopal Poshak",
    description: "Beautiful handcrafted dresses and accessories for your Laddu Gopal. Order now via WhatsApp!",
    url: "https://rudranjalistore.vercel.app",
    siteName: "Rudraanjali Store",
    images: [
      {
        url: "/og-image.png", // নিশ্চিত করুন public/og-image.png ফাইলটি আছে
        width: 1200,
        height: 630,
        alt: "Rudraanjali Store Laddu Gopal Collection",
      },
    ],
    locale: "en_IN",
    type: "website",
  },
  // Google Search Console ভেরিফিকেশনের জন্য (প্রয়োজন হলে কোডটি বসাবেন)
  verification: {
    google: "your-google-verification-code", 
  },
};

export const viewport: Viewport = {
  themeColor: "#d97706",
  width: "device-width",
  initialScale: 1,
}

function hexToHsl(hex: string): string {
  const value = hex.slice(1)
  const r = Number.parseInt(value.slice(0, 2), 16) / 255
  const g = Number.parseInt(value.slice(2, 4), 16) / 255
  const b = Number.parseInt(value.slice(4, 6), 16) / 255
  const max = Math.max(r, g, b)
  const min = Math.min(r, g, b)
  const lightness = (max + min) / 2
  let hue = 0
  let saturation = 0
  if (max !== min) {
    const delta = max - min
    saturation = lightness > 0.5 ? delta / (2 - max - min) : delta / (max + min)
    if (max === r) hue = (g - b) / delta + (g < b ? 6 : 0)
    else if (max === g) hue = (b - r) / delta + 2
    else hue = (r - g) / delta + 4
    hue /= 6
  }
  return `${Math.round(hue * 360)} ${Math.round(saturation * 100)}% ${Math.round(lightness * 100)}%`
}

function foregroundToken(hex: string): string {
  const value = hex.slice(1)
  const channels = [0, 2, 4].map((offset) => Number.parseInt(value.slice(offset, offset + 2), 16) / 255)
  const brightness = (channels[0] * 299 + channels[1] * 587 + channels[2] * 114) / 1000
  return brightness > 0.58 ? "0 0% 10%" : "0 0% 100%"
}

export default async function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode
}>) {
  const [appearance, navigation, offerPopup] = await Promise.all([
    getAppearanceSettings(),
    getNavigationMenu(),
    getOfferPopupSettings(),
  ])
  const themeStyle = {
    ...(appearance?.primary ? {
      "--primary": hexToHsl(appearance.primary),
      "--ring": hexToHsl(appearance.primary),
      "--primary-foreground": foregroundToken(appearance.primary),
    } : {}),
    ...(appearance?.accent ? {
      "--accent": hexToHsl(appearance.accent),
      "--accent-foreground": foregroundToken(appearance.accent),
    } : {}),
    ...(appearance?.background ? { "--background": hexToHsl(appearance.background) } : {}),
    ...(appearance?.foreground ? { "--foreground": hexToHsl(appearance.foreground) } : {}),
  } as CSSProperties
  return (
    <html lang="en" className={`${notoSans.variable} ${notoSerif.variable}`}>
      <body style={themeStyle} className="font-sans antialiased min-h-screen flex flex-col">
        <SiteHeader items={navigation} />
        <main className="flex-grow">{children}</main>
        <SiteFooter />
        <OfferPopup settings={offerPopup} />
      </body>
    </html>
  )
}