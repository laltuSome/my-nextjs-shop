import type { Metadata } from "next"
import { notFound } from "next/navigation"
import { CmsPageRenderer } from "@/components/cms-page-renderer"
import { getCmsPageBySlug } from "@/lib/wordpress"
import { getStoreSettings } from "@/lib/store-settings"

type PageProps = { params: Promise<{ slug: string }> }

function isNoindex(value: number | boolean | undefined): boolean {
  return value === true || value === 1
}

function getCanonical(value: string | null | undefined, fallback: URL): URL {
  if (!value) return fallback
  try {
    const candidate = new URL(value, fallback)
    return candidate.protocol === "http:" || candidate.protocol === "https:" ? candidate : fallback
  } catch {
    return fallback
  }
}

export async function generateMetadata({ params }: PageProps): Promise<Metadata> {
  const { slug } = await params
  const [page, settings] = await Promise.all([getCmsPageBySlug(slug), getStoreSettings()])
  if (!page) return { title: "Page not found", robots: { index: false, follow: false } }
  const fallbackCanonical = new URL(`/${encodeURIComponent(page.slug)}`, settings.websiteUrl)
  const canonical = getCanonical(page.canonical_url, fallbackCanonical)
  const noindex = isNoindex(page.noindex)
  const title = page.seo_title || page.title
  const description = page.seo_description || settings.seoDescription
  const image = page.og_image ? getCanonical(page.og_image, canonical).toString() : settings.logoUrl || undefined

  return {
    metadataBase: new URL(settings.websiteUrl),
    title,
    description,
    alternates: { canonical },
    robots: { index: settings.robots.index && !noindex, follow: settings.robots.follow && !noindex },
    openGraph: { title, description, url: canonical, siteName: settings.websiteName, images: image ? [{ url: image, alt: title }] : [], type: "article" },
  }
}

export default async function CmsPage({ params }: PageProps) {
  const { slug } = await params
  const page = await getCmsPageBySlug(slug)
  if (!page) notFound()
  return <CmsPageRenderer page={page} />
}
