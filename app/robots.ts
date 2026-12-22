import type { MetadataRoute } from "next"
import { getStoreSettings } from "@/lib/store-settings"

export default async function robots(): Promise<MetadataRoute.Robots> {
  const settings = await getStoreSettings()
  return {
    rules: {
      userAgent: "*",
      allow: settings.robots.index ? "/" : undefined,
      disallow: settings.robots.index ? ["/admin", "/api", "/checkout", "/search"] : "/",
    },
    sitemap: new URL("/sitemap.xml", settings.websiteUrl).toString(),
  }
}
