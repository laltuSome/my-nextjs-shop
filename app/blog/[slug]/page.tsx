import type { Metadata } from "next"
import { notFound } from "next/navigation"
import Image from "next/image"
import Link from "next/link"
import { getCmsPostBySlug } from "@/lib/wordpress"
import { getStoreSettings } from "@/lib/store-settings"

type PageProps = { params: Promise<{ slug: string }> }

function isNoindex(value: number | boolean | undefined): boolean {
  return value === true || value === 1
}

export async function generateMetadata({ params }: PageProps): Promise<Metadata> {
  const { slug } = await params
  const [post, settings] = await Promise.all([getCmsPostBySlug(slug), getStoreSettings()])
  if (!post) return { title: "Article not found", robots: { index: false, follow: false } }
  const title = post.seo_title || post.title
  const description = post.seo_description || post.excerpt || settings.seoDescription
  const canonical = post.canonical_url ? new URL(post.canonical_url, settings.websiteUrl) : new URL(`/blog/${encodeURIComponent(post.slug)}`, settings.websiteUrl)
  return {
    metadataBase: new URL(settings.websiteUrl),
    title,
    description,
    alternates: { canonical },
    robots: { index: settings.robots.index && !isNoindex(post.noindex), follow: settings.robots.follow && !isNoindex(post.noindex) },
    openGraph: { title, description, url: canonical, siteName: settings.websiteName, images: post.featured_image ? [{ url: post.featured_image, alt: post.title }] : [], type: "article", publishedTime: post.published_at || undefined },
  }
}

export default async function BlogPostPage({ params }: PageProps) {
  const { slug } = await params
  const [post, settings] = await Promise.all([getCmsPostBySlug(slug), getStoreSettings()])
  if (!post) notFound()
  const canonical = post.canonical_url ? new URL(post.canonical_url, settings.websiteUrl).toString() : new URL(`/blog/${encodeURIComponent(post.slug)}`, settings.websiteUrl).toString()
  const structuredData = JSON.stringify({
    "@context": "https://schema.org",
    "@type": "Article",
    headline: post.title,
    description: post.seo_description || post.excerpt || undefined,
    datePublished: post.published_at || undefined,
    image: post.featured_image || undefined,
    mainEntityOfPage: canonical,
    publisher: { "@type": "Organization", name: settings.websiteName, url: settings.websiteUrl },
  }).replace(/</g, "\\u003c")

  return <main className="mx-auto min-h-[60vh] max-w-4xl px-4 py-12">
    <Link href="/blog" className="text-sm font-medium text-primary underline-offset-4 hover:underline">Back to articles</Link>
    <article className="mt-6">
      {post.published_at && <time dateTime={post.published_at} className="text-sm text-muted-foreground">{new Intl.DateTimeFormat("en-IN", { dateStyle: "long" }).format(new Date(post.published_at))}</time>}
      {post.tags?.length ? <ul aria-label="Article tags" className="mt-3 flex flex-wrap gap-2">{post.tags.map((tag) => <li key={tag.id} className="rounded-full border px-3 py-1 text-xs text-muted-foreground">{tag.name}</li>)}</ul> : null}
      <h1 className="mt-3 text-balance font-serif text-4xl font-bold md:text-5xl">{post.title}</h1>
      {post.featured_image && <div className="relative mt-8 aspect-[16/9] overflow-hidden rounded-xl bg-muted"><Image src={post.featured_image} alt={post.title} fill unoptimized className="object-cover" priority /></div>}
      {post.excerpt && <p className="mt-8 text-lg leading-relaxed text-muted-foreground">{post.excerpt}</p>}
      <div className="mt-8 whitespace-pre-line text-base leading-relaxed text-foreground">{post.content}</div>
    </article>
    <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: structuredData }} />
  </main>
}
