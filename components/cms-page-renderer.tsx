import Image from "next/image"
import Link from "next/link"
import { CategoryGrid } from "@/components/category-grid"
import { ProductSection } from "@/components/product-section"
import { getCategories, getCmsContentBlocks, getProducts, type CmsPageRecord } from "@/lib/wordpress"

type Section = Record<string, unknown> & { type?: string; title?: string; subtitle?: string }

function getText(value: unknown): string {
  return typeof value === "string" ? value : ""
}

function getImageUrl(value: unknown): string {
  if (typeof value !== "string" || value.length > 2048) return ""
  if (value.startsWith("/") && !value.startsWith("//") && !value.includes("\\")) return value
  try {
    const url = new URL(value)
    return url.protocol === "https:" || url.protocol === "http:" ? url.toString() : ""
  } catch {
    return ""
  }
}

export async function CmsPageRenderer({ page }: { page: CmsPageRecord }) {
  const sections = Array.isArray(page.sections) ? page.sections.filter((section): section is Section => Boolean(section) && typeof section === "object" && !Array.isArray(section)) : []
  const wantsProducts = sections.some((section) => ["products", "bestsellers", "new-arrivals", "combos"].includes(String(section.type)))
  const wantsCategories = sections.some((section) => section.type === "categories")
  const wantsBlocks = sections.some((section) => section.type === "block")
  const [catalog, categories, contentBlocks] = await Promise.all([
    wantsProducts ? getProducts({ perPage: 100 }) : Promise.resolve({ products: [], total: 0 }),
    wantsCategories ? getCategories() : Promise.resolve([]),
    wantsBlocks ? getCmsContentBlocks() : Promise.resolve([]),
  ])

  const schema = page.schema_json && typeof page.schema_json === "object"
    ? JSON.stringify(page.schema_json).replace(/</g, "\\u003c")
    : null

  return <main className="min-h-screen">
    <header className="mx-auto max-w-5xl px-4 py-12 sm:py-16">
      <h1 className="text-balance font-serif text-4xl font-bold text-foreground md:text-5xl">{page.title}</h1>
    </header>
    {sections.length ? <div className="flex flex-col">
      {sections.map((section, index) => {
        const title = getText(section.title)
        const subtitle = getText(section.subtitle)
        switch (section.type) {
          case "categories":
            return categories.length ? <CategoryGrid key={`${section.type}-${index}`} categories={categories} /> : null
          case "bestsellers":
            return <ProductSection key={`${section.type}-${index}`} title={title || "Bestsellers"} subtitle={subtitle || undefined} products={catalog.products.filter((product) => product.isBestseller)} viewAllHref="/products?bestseller=true" />
          case "new-arrivals":
            return <ProductSection key={`${section.type}-${index}`} title={title || "New arrivals"} subtitle={subtitle || undefined} products={catalog.products.filter((product) => product.isNewArrival)} viewAllHref="/products?new=true" />
          case "combos":
            return <ProductSection key={`${section.type}-${index}`} title={title || "Featured collection"} subtitle={subtitle || undefined} products={catalog.products.filter((product) => product.isCombo)} viewAllHref="/products" />
          case "products":
            return <ProductSection key={`${section.type}-${index}`} title={title || "Products"} subtitle={subtitle || undefined} products={catalog.products} viewAllHref="/products" />
          case "image": {
            const src = getImageUrl(section.imageUrl ?? section.image_url)
            return src ? <figure key={`${section.type}-${index}`} className="mx-auto w-full max-w-6xl px-4 py-8">
              <Image src={src} alt={getText(section.alt) || title || page.title} width={1600} height={900} unoptimized className="h-auto max-h-[70vh] w-full rounded-xl object-cover" />
              {getText(section.caption) && <figcaption className="mt-2 text-center text-sm text-muted-foreground">{getText(section.caption)}</figcaption>}
            </figure> : null
          }
          case "text":
          case "rich-text":
            return <section key={`${section.type}-${index}`} className="mx-auto w-full max-w-4xl px-4 py-8">
              {title && <h2 className="mb-4 text-2xl font-semibold text-foreground">{title}</h2>}
              <p className="whitespace-pre-line text-base leading-relaxed text-muted-foreground">{getText(section.content ?? section.text)}</p>
            </section>
          case "block": {
            const block = contentBlocks.find((item) => item.slug === getText(section.blockSlug))
            return block ? <section key={`${section.type}-${index}`} className="mx-auto w-full max-w-4xl px-4 py-8">
              <h2 className="mb-4 text-2xl font-semibold text-foreground">{block.title}</h2>
              <p className="whitespace-pre-line text-base leading-relaxed text-muted-foreground">{block.content}</p>
            </section> : null
          }
          case "button": {
            const href = getText(section.href)
            const label = getText(section.label)
            return href.startsWith("/") && !href.startsWith("//") && label ? <section key={`${section.type}-${index}`} className="mx-auto w-full max-w-4xl px-4 py-6"><Link href={href} className="inline-flex rounded-md bg-primary px-5 py-3 font-medium text-primary-foreground hover:bg-primary/90">{label}</Link></section> : null
          }
          default:
            return null
        }
      })}
    </div> : <article className="mx-auto max-w-4xl px-4 pb-16">
      <p className="whitespace-pre-line text-base leading-relaxed text-muted-foreground">{page.content}</p>
    </article>}
    {schema && <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: schema }} />}
  </main>
}
