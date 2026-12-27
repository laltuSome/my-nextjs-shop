import type { Metadata } from "next"
import { notFound } from "next/navigation"
import { CmsPageRenderer } from "@/components/cms-page-renderer"
import { getCmsPage } from "@/lib/cms-api"

interface Props {
  params: Promise<{ slug: string }>
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params
  const page = await getCmsPage(slug)
  if (!page) return { title: "Page Not Found" }
  return {
    title: page.seoTitle || page.title,
    description: page.metaDescription || undefined,
    alternates: page.canonicalUrl ? { canonical: page.canonicalUrl } : undefined,
    robots: page.noindex ? { index: false, follow: false } : undefined,
  }
}

export default async function CmsPage({ params }: Props) {
  const { slug } = await params
  const page = await getCmsPage(slug)
  if (!page) notFound()
  return <CmsPageRenderer page={page} />
}
