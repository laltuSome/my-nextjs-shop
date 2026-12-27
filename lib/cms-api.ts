export interface CmsFieldDefinition {
  key: string
  label: string
  type: "text" | "textarea" | "number" | "url" | "image" | "gallery" | "editor" | "checkbox" | "select" | "repeater"
  required?: boolean
  options?: string[]
  subfields?: CmsFieldDefinition[]
}

export interface CmsSection {
  id?: number
  type: string
  label: string
  content: Record<string, unknown>
  sortOrder: number
}

export interface CmsCategory {
  id: number
  name: string
  slug: string
  image?: string | null
}

export interface CmsPage {
  id: number
  title: string
  slug: string
  template: string
  featuredImage?: string | null
  seoTitle?: string | null
  metaDescription?: string | null
  canonicalUrl?: string | null
  noindex?: boolean | number
  content: Record<string, unknown>
  sections: CmsSection[]
  templateConfig?: {
    layout: string
    fields: CmsFieldDefinition[]
  }
}

export interface CmsPost {
  id: number
  title: string
  slug: string
  template: string
  excerpt?: string | null
  featuredImage?: string | null
  seoTitle?: string | null
  metaDescription?: string | null
  canonicalUrl?: string | null
  noindex?: boolean | number
  createdAt?: string
  content: Record<string, unknown>
  categories: CmsCategory[]
  templateConfig?: {
    layout: string
    fields: CmsFieldDefinition[]
  }
}

const apiBaseUrl = process.env.NEXT_PUBLIC_API_BASE_URL?.replace(/\/$/, "")

async function request<T>(path: string): Promise<T | null> {
  if (!apiBaseUrl) return null
  try {
    const response = await fetch(`${apiBaseUrl}${path}`, { cache: "no-store" })
    if (!response.ok) return null
    return (await response.json()) as T
  } catch {
    return null
  }
}

export async function getCmsPage(slug: string): Promise<CmsPage | null> {
  const result = await request<{ page?: CmsPage }>(`/pages/${encodeURIComponent(slug)}`)
  return result?.page ?? null
}

export async function getCmsPost(slug: string): Promise<CmsPost | null> {
  const result = await request<{ post?: CmsPost }>(`/posts/${encodeURIComponent(slug)}`)
  return result?.post ?? null
}

export async function getCmsPosts(): Promise<CmsPost[]> {
  const result = await request<{ posts?: CmsPost[] }>("/posts?perPage=50")
  return result?.posts ?? []
}
