import type { Metadata } from "next"
import { notFound } from "next/navigation"
import { CmsPostRenderer } from "@/components/cms-page-renderer"
import { getCmsPost } from "@/lib/cms-api"

interface Props {
  params: Promise<{ slug: string }>
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params
  const post = await getCmsPost(slug)
  if (!post) return { title: "Article Not Found" }
  return {
    title: post.seoTitle || post.title,
    description: post.metaDescription || post.excerpt || undefined,
    alternates: post.canonicalUrl ? { canonical: post.canonicalUrl } : undefined,
    robots: post.noindex ? { index: false, follow: false } : undefined,
  }
}

export default async function BlogPostPage({ params }: Props) {
  const { slug } = await params
  const post = await getCmsPost(slug)
  if (!post) notFound()
  return <CmsPostRenderer post={post} />
}
