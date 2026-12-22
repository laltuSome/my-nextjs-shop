import type { Metadata } from "next"
import { getStoreSettings } from "@/lib/store-settings"

export async function generateMetadata(): Promise<Metadata> {
  const settings = await getStoreSettings()
  return { title: "Puja Fardo", description: settings.seoDescription, alternates: { canonical: new URL("/puja-fardo", settings.websiteUrl) }, robots: { index: settings.robots.index, follow: settings.robots.follow } }
}

export default function PujaFardoLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  return children
}
