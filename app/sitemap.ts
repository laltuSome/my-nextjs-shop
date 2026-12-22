import type { MetadataRoute } from "next"
import { getCmsPages, getCmsPosts, getCategories, getProducts } from "@/lib/wordpress"
import { getStoreSettings } from "@/lib/store-settings"

function canonical(value: string | null | undefined, fallback: string): string {
  if (!value) return fallback
  try {
    const url = new URL(value, fallback)
    return url.protocol === "http:" || url.protocol === "https:" ? url.toString() : fallback
  } catch {
    return fallback
  }
}

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const [settings, { products }, categories, pages, posts] = await Promise.all([
    getStoreSettings(),
    getProducts({ perPage: 100 }),
    getCategories(),
    getCmsPages(),
    getCmsPosts(),
  ])
  const base = new URL(settings.websiteUrl)
  const fixedRoutes = ["/", "/products", "/puja-fardo", "/blog"].map((path) => ({
    url: new URL(path, base).toString(),
    lastModified: new Date(),
    changeFrequency: "daily" as const,
    priority: path === "/" ? 1 : 0.7,
  }))
  const categoryRoutes = categories.map((category) => ({
    url: new URL(`/category/${encodeURIComponent(category.slug)}`, base).toString(),
    changeFrequency: "weekly" as const,
    priority: 0.6,
  }))
  const productRoutes = products.filter((product) => !product.noindex).map((product) => ({
    url: canonical(product.canonicalUrl, new URL(`/product/${encodeURIComponent(product.slug)}`, base).toString()),
    lastModified: product.updatedAt ? new Date(product.updatedAt) : undefined,
    changeFrequency: "weekly" as const,
    priority: 0.7,
  }))
  const pageRoutes = pages.filter((page) => !page.noindex).map((page) => ({
    url: canonical(page.canonical_url, new URL(`/${encodeURIComponent(page.slug)}`, base).toString()),
    lastModified: page.updated_at ? new Date(page.updated_at) : undefined,
    changeFrequency: "monthly" as const,
    priority: 0.5,
  }))
  const postRoutes = posts.filter((post) => !post.noindex).map((post) => ({
    url: canonical(post.canonical_url, new URL(`/blog/${encodeURIComponent(post.slug)}`, base).toString()),
    lastModified: post.updated_at ? new Date(post.updated_at) : post.published_at ? new Date(post.published_at) : undefined,
    changeFrequency: "monthly" as const,
    priority: 0.5,
  }))
  return [...fixedRoutes, ...categoryRoutes, ...productRoutes, ...pageRoutes, ...postRoutes]
}
