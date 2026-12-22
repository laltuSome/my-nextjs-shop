import type { Metadata } from "next"
import Link from "next/link"
import Image from "next/image"
import { getCmsPosts } from "@/lib/wordpress"
import { getStoreSettings } from "@/lib/store-settings"

export async function generateMetadata(): Promise<Metadata> {
  const settings = await getStoreSettings()
  return { title: "Articles", description: settings.seoDescription, alternates: { canonical: new URL("/blog", settings.websiteUrl) } }
}

export default async function BlogIndexPage() {
  const [posts, settings] = await Promise.all([getCmsPosts(), getStoreSettings()])
  return <main className="mx-auto min-h-[60vh] max-w-6xl px-4 py-12" aria-labelledby="blog-title">
    <header className="mb-10"><h1 id="blog-title" className="text-balance font-serif text-4xl font-bold">Articles</h1><p className="mt-3 max-w-2xl leading-relaxed text-muted-foreground">{settings.description}</p></header>
    {posts.length ? <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
      {posts.map((post) => <article key={post.id} className="overflow-hidden rounded-xl border bg-card text-card-foreground">
        {post.featured_image && <div className="relative aspect-[16/10] bg-muted"><Image src={post.featured_image} alt={post.title} fill unoptimized className="object-cover" /></div>}
        <div className="flex flex-col gap-3 p-5">
          {post.published_at && <time className="text-sm text-muted-foreground" dateTime={post.published_at}>{new Intl.DateTimeFormat("en-IN", { dateStyle: "medium" }).format(new Date(post.published_at))}</time>}
          {post.tags?.length ? <ul aria-label="Article tags" className="flex flex-wrap gap-2">{post.tags.map((tag) => <li key={tag.id} className="rounded-full border px-3 py-1 text-xs text-muted-foreground">{tag.name}</li>)}</ul> : null}
          <h2 className="text-xl font-semibold"><Link href={`/blog/${post.slug}`} className="hover:text-primary">{post.title}</Link></h2>
          {post.excerpt && <p className="line-clamp-3 text-sm leading-relaxed text-muted-foreground">{post.excerpt}</p>}
          <Link href={`/blog/${post.slug}`} className="mt-1 w-fit text-sm font-medium text-primary underline-offset-4 hover:underline">Read article</Link>
        </div>
      </article>)}
    </div> : <p className="rounded-xl border p-8 text-sm text-muted-foreground">No published articles are available.</p>}
  </main>
}
