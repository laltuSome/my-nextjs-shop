import type { Metadata } from "next"
import Image from "next/image"
import Link from "next/link"
import { getCmsPosts } from "@/lib/cms-api"
import { shouldUnoptimizeImage } from "@/lib/image-utils"

export const metadata: Metadata = {
  title: "Store Journal",
  description: "Articles and updates from Rudranjali Store.",
}

export default async function BlogIndexPage() {
  const posts = await getCmsPosts()
  return (
    <section className="mx-auto max-w-7xl px-4 py-10">
      <header className="mb-8">
        <h1 className="font-serif text-4xl font-bold text-primary">Store Journal</h1>
      </header>
      {posts.length ? (
        <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
          {posts.map((post) => (
            <article key={post.id} className="overflow-hidden rounded-2xl border bg-card">
              <Link href={`/blog/${post.slug}`}>
                {post.featuredImage && <Image src={post.featuredImage} alt={post.title} width={800} height={500} unoptimized={shouldUnoptimizeImage(post.featuredImage)} className="h-56 w-full object-cover" />}
                <div className="space-y-3 p-5">
                  <h2 className="text-xl font-bold">{post.title}</h2>
                  {post.excerpt && <p className="text-sm text-muted-foreground">{post.excerpt}</p>}
                  <div className="flex flex-wrap gap-2">
                    {post.categories.map((category) => <span key={category.id} className="rounded-full bg-muted px-3 py-1 text-xs">{category.name}</span>)}
                  </div>
                </div>
              </Link>
            </article>
          ))}
        </div>
      ) : (
        <p className="rounded-xl bg-muted/40 p-8 text-muted-foreground">No articles have been published yet.</p>
      )}
    </section>
  )
}
