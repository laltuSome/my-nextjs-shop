import Link from "next/link"
import type { ReactNode } from "react"
import { getCategories, getProducts } from "@/lib/store-api"
import type { CmsFieldDefinition, CmsPage, CmsPost, CmsSection } from "@/lib/cms-api"
import { CategoryGrid } from "@/components/category-grid"
import { ProductCard } from "@/components/product-card"

function text(value: unknown): string {
  return typeof value === "string" || typeof value === "number" ? String(value) : ""
}

function safeHref(value: unknown): string | null {
  const href = text(value).trim()
  if (href.startsWith("/") && !href.startsWith("//")) return href
  if (/^https:\/\/[^\s]+$/i.test(href)) return href
  if (/^http:\/\/(?:localhost|127\.0\.0\.1|\[::1\])(?::\d+)?(?:\/|$)/i.test(href)) return href
  return null
}

function CmsImage({ src, alt, className }: { src: unknown; alt: unknown; className?: string }) {
  const image = safeHref(src)
  if (!image) return null
  return <img src={image} alt={text(alt)} className={className ?? "h-auto max-w-full rounded-xl"} />
}

function inlineContent(value: string): ReactNode[] {
  const pattern = /\*\*([^*]+)\*\*|\*([^*]+)\*|\[([^\]]+)\]\(([^)]+)\)/g
  const nodes: ReactNode[] = []
  let cursor = 0
  let match: RegExpExecArray | null
  while ((match = pattern.exec(value))) {
    if (match.index > cursor) nodes.push(<span key={`text-${cursor}`}>{value.slice(cursor, match.index)}</span>)
    if (match[1]) nodes.push(<strong key={`bold-${match.index}`}>{match[1]}</strong>)
    else if (match[2]) nodes.push(<em key={`italic-${match.index}`}>{match[2]}</em>)
    else {
      const href = safeHref(match[4])
      nodes.push(href
        ? <Link key={`link-${match.index}`} href={href} className="text-primary underline">{match[3]}</Link>
        : <span key={`text-${match.index}`}>{match[3]}</span>)
    }
    cursor = pattern.lastIndex
  }
  if (cursor < value.length) nodes.push(<span key={`text-${cursor}`}>{value.slice(cursor)}</span>)
  return nodes
}

function SafeRichText({ value }: { value: unknown }) {
  const paragraphs = text(value).split(/\n\s*\n/).filter(Boolean)
  return (
    <div className="space-y-3 leading-8">
      {paragraphs.map((paragraph, index) => <p key={index} className="whitespace-pre-line">{inlineContent(paragraph)}</p>)}
    </div>
  )
}

async function SectionContent({ section }: { section: CmsSection }) {
  const data = section.content ?? {}
  switch (section.type) {
    case "heading": {
      const heading = text(data.text)
      const level = Number(data.level)
      if (level === 3) return <h3 className="text-2xl font-bold">{heading}</h3>
      if (level === 4) return <h4 className="text-xl font-bold">{heading}</h4>
      return <h2 className="text-3xl font-serif font-bold text-primary">{heading}</h2>
    }
    case "text":
    case "rich_text":
      return <p className="whitespace-pre-line leading-8 text-foreground">{text(data.text)}</p>
    case "editor":
      return <SafeRichText value={data.text} />
    case "image":
      const caption = text(data.caption)
      return (
        <figure className="space-y-2">
          <CmsImage src={data.url} alt={data.alt} className="mx-auto max-h-[680px] rounded-2xl object-cover" />
          {caption && <figcaption className="text-center text-sm text-muted-foreground">{caption}</figcaption>}
        </figure>
      )
    case "button": {
      const href = safeHref(data.url)
      if (!href) return null
      return <Link href={href} className="inline-flex rounded-lg bg-primary px-5 py-3 font-semibold text-primary-foreground">{text(data.label) || "Learn more"}</Link>
    }
    case "gallery": {
      const images = Array.isArray(data.images) ? data.images : []
      return <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{images.map((image, index) => {
        const record = image && typeof image === "object" ? image as Record<string, unknown> : {}
        return <CmsImage key={`${section.id ?? section.sortOrder}-${index}`} src={record.url} alt={record.alt} className="h-full max-h-96 w-full rounded-xl object-cover" />
      })}</div>
    }
    case "product_grid": {
      const { products } = await getProducts({ perPage: Math.min(12, Math.max(1, Number(data.perPage) || 4)) })
      return <div className="grid grid-cols-2 gap-5 md:grid-cols-3">{products.map((product) => <ProductCard key={product.id} product={product} />)}</div>
    }
    case "category_grid": {
      const categories = await getCategories()
      return <CategoryGrid categories={categories} />
    }
    default:
      return <p className="rounded border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">Unsupported content block: {section.type}</p>
  }
}

function CustomFieldValue({ field, value }: { field: CmsFieldDefinition; value: unknown }) {
  if (field.type === "image") return <CmsImage src={value} alt={field.label} />
  if (field.type === "gallery") {
    const images = Array.isArray(value) ? value : []
    return <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{images.map((image, index) => <CmsImage key={index} src={image} alt={`${field.label} ${index + 1}`} className="h-full max-h-96 w-full rounded-xl object-cover" />)}</div>
  }
  if (field.type === "editor") return <SafeRichText value={value} />
  if (field.type === "repeater") {
    const rows = Array.isArray(value) ? value : []
    return (
      <div className="space-y-4">
        {rows.map((entry, rowIndex) => {
          const row = entry && typeof entry === "object" ? entry as Record<string, unknown> : {}
          return (
            <dl key={rowIndex} className="grid gap-4 rounded-xl border border-border p-4 sm:grid-cols-2">
              {(field.subfields ?? []).filter((subfield) => row[subfield.key] !== undefined && row[subfield.key] !== "").map((subfield) => (
                <div key={subfield.key}>
                  <dt className="text-xs font-bold uppercase tracking-wide text-muted-foreground">{subfield.label}</dt>
                  <dd className="mt-1 whitespace-pre-line"><CustomFieldValue field={subfield} value={row[subfield.key]} /></dd>
                </div>
              ))}
            </dl>
          )
        })}
      </div>
    )
  }
  if (field.type === "checkbox") return <>{value ? "Yes" : "No"}</>
  if (field.type === "url") {
    const href = safeHref(value)
    return href ? <Link href={href} className="text-primary underline">{text(value)}</Link> : <>{text(value)}</>
  }
  return <>{text(value)}</>
}

function CustomFields({ item }: { item: Pick<CmsPage | CmsPost, "templateConfig" | "content"> }) {
  const fields = item.templateConfig?.fields ?? []
  const values = item.content?.fields
  if (!fields.length || !values || typeof values !== "object") return null
  const record = values as Record<string, unknown>
  const visible = fields.filter((field) => {
    const value = record[field.key]
    return value !== undefined && value !== "" && (!Array.isArray(value) || value.length > 0)
  })
  if (!visible.length) return null
  return (
    <dl className="grid gap-5 rounded-2xl bg-muted/40 p-6 sm:grid-cols-2">
      {visible.map((field) => (
        <div key={field.key}>
          <dt className="text-xs font-bold uppercase tracking-wide text-muted-foreground">{field.label}</dt>
          <dd className="mt-1 whitespace-pre-line"><CustomFieldValue field={field} value={record[field.key]} /></dd>
        </div>
      ))}
    </dl>
  )
}

export async function CmsPageRenderer({ page }: { page: CmsPage }) {
  const sections = [...page.sections].sort((a, b) => a.sortOrder - b.sortOrder)
  const layoutClass = page.templateConfig?.layout === "landing"
    ? "max-w-7xl"
    : page.templateConfig?.layout === "editorial"
      ? "max-w-3xl"
      : "max-w-5xl"
  return (
    <article className={`mx-auto w-full ${layoutClass} space-y-8 px-4 py-10`}>
      <header className="space-y-5">
        <h1 className="font-serif text-4xl font-bold text-primary md:text-5xl">{page.title}</h1>
        {page.featuredImage && <CmsImage src={page.featuredImage} alt={page.title} className="max-h-[560px] w-full rounded-2xl object-cover" />}
      </header>
      <CustomFields item={page} />
      {sections.filter((section) => section.type !== "category_grid").map((section) => (
        <section key={section.id ?? `${section.type}-${section.sortOrder}`} className="space-y-4">
          {section.label && section.type !== "heading" && <h2 className="text-xl font-semibold">{section.label}</h2>}
          <SectionContent section={section} />
        </section>
      ))}
      {sections.filter((section) => section.type === "category_grid").map((section) => (
        <section key={section.id ?? `${section.type}-${section.sortOrder}`}>
          <SectionContent section={section} />
        </section>
      ))}
    </article>
  )
}

export function CmsPostRenderer({ post }: { post: CmsPost }) {
  const blocks = Array.isArray(post.content?.sections) ? post.content.sections as CmsSection[] : []
  return (
    <article className="mx-auto max-w-3xl space-y-8 px-4 py-10">
      <header className="space-y-4">
        <Link href="/blog" className="text-sm font-semibold text-primary">← Blog</Link>
        <h1 className="font-serif text-4xl font-bold text-primary md:text-5xl">{post.title}</h1>
        {post.categories.map((category) => <Link key={category.id} href={`/blog?category=${encodeURIComponent(category.slug)}`} className="mr-2 inline-flex rounded-full bg-muted px-3 py-1 text-xs">{category.name}</Link>)}
        {post.featuredImage && <CmsImage src={post.featuredImage} alt={post.title} className="max-h-[560px] w-full rounded-2xl object-cover" />}
        {post.excerpt && <p className="text-lg text-muted-foreground">{post.excerpt}</p>}
      </header>
      <CustomFields item={post} />
      <div className="space-y-8">
        {blocks.map((section, index) => <section key={section.id ?? `${section.type}-${index}`} className="space-y-4"><SectionContent section={section} /></section>)}
      </div>
    </article>
  )
}
