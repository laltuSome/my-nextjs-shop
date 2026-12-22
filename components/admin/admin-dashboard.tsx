"use client"

import { useState } from "react"
import useSWR, { useSWRConfig } from "swr"
import { BarChart3, Box, Database, FileText, Image, LayoutDashboard, LogOut, Menu, PackageCheck, Settings2, ShoppingBag, Users } from "lucide-react"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Separator } from "@/components/ui/separator"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"
import { Textarea } from "@/components/ui/textarea"
import { cmsApiBase, cmsRequest, type ApiSession, type ApiUser } from "@/lib/cms-api"
import { LoginForm } from "@/components/admin/login-form"
import { MediaLibrary } from "@/components/admin/media-library"

type Row = Record<string, unknown> & { id?: number }
type Section = { key: string; label: string; icon: typeof Box; roles?: ApiUser["role"][] }

const sections: Section[] = [
  { key: "overview", label: "Overview", icon: LayoutDashboard },
  { key: "orders", label: "Orders", icon: ShoppingBag, roles: ["owner", "admin", "staff"] },
  { key: "products", label: "Products", icon: Box, roles: ["owner", "admin", "editor"] },
  { key: "categories", label: "Categories", icon: PackageCheck, roles: ["owner", "admin", "editor"] },
  { key: "variants", label: "Product variants", icon: PackageCheck, roles: ["owner", "admin", "editor"] },
  { key: "pages", label: "Pages", icon: FileText, roles: ["owner", "admin", "editor"] },
  { key: "posts", label: "Posts", icon: FileText, roles: ["owner", "admin", "editor"] },
  { key: "tags", label: "Tags", icon: FileText, roles: ["owner", "admin", "editor"] },
  { key: "content-blocks", label: "Reusable content blocks", icon: FileText, roles: ["owner", "admin", "editor"] },
  { key: "puja-items", label: "Puja items", icon: PackageCheck, roles: ["owner", "admin", "editor"] },
  { key: "puja-presets", label: "Puja presets", icon: PackageCheck, roles: ["owner", "admin", "editor"] },
  { key: "puja-requests", label: "Puja requests", icon: ShoppingBag, roles: ["owner", "admin", "staff"] },
  { key: "media", label: "Media library", icon: Image, roles: ["owner", "admin", "editor"] },
  { key: "customers", label: "Customers", icon: Users, roles: ["owner", "admin"] },
  { key: "payments", label: "Payments", icon: ShoppingBag, roles: ["owner", "admin"] },
  { key: "reports", label: "Reports", icon: BarChart3, roles: ["owner", "admin"] },
  { key: "settings", label: "Settings", icon: Settings2, roles: ["owner", "admin"] },
  { key: "menus", label: "Menus", icon: Menu, roles: ["owner", "admin", "editor"] },
  { key: "redirects", label: "Redirects", icon: FileText, roles: ["owner", "admin"] },
  { key: "users", label: "Staff accounts", icon: Users, roles: ["owner"] },
  { key: "activity", label: "Activity log", icon: FileText, roles: ["owner", "admin"] },
  { key: "backups", label: "Backup & restore", icon: Database, roles: ["owner"] },
]

const fields: Record<string, { key: string; label: string; kind?: "long" | "json" | "sections" | "number" | "toggle" | "password"; required?: boolean }[]> = {
  products: [
    { key: "name", label: "Product name", required: true }, { key: "slug", label: "URL slug", required: true },
    { key: "sku", label: "SKU" }, { key: "regular_price", label: "Price (INR)", kind: "number", required: true },
    { key: "sale_price", label: "Sale price (INR)", kind: "number" }, { key: "stock", label: "Stock", kind: "number" },
    { key: "status", label: "Status" }, { key: "image_url", label: "Image URL" }, { key: "gallery", label: "Gallery JSON", kind: "json" },
    { key: "excerpt", label: "Short description", kind: "long" }, { key: "description", label: "Description", kind: "long" },
    { key: "material", label: "Material" }, { key: "size_guide_url", label: "Size guide URL" }, { key: "category_ids", label: "Category IDs JSON", kind: "json" },
    { key: "is_bestseller", label: "Bestseller (0 or 1)", kind: "toggle" }, { key: "is_new_arrival", label: "New arrival (0 or 1)", kind: "toggle" },
    { key: "is_combo", label: "Combo (0 or 1)", kind: "toggle" }, { key: "thakur_type", label: "Thakur type" },
    { key: "seo_title", label: "SEO title" }, { key: "seo_description", label: "SEO description" }, { key: "canonical_url", label: "Canonical URL" }, { key: "noindex", label: "Noindex (0 or 1)", kind: "toggle" },
  ],
  categories: [{ key: "name", label: "Name", required: true }, { key: "slug", label: "Slug", required: true }, { key: "description", label: "Description", kind: "long" }, { key: "image_url", label: "Image URL" }, { key: "sort_order", label: "Sort order", kind: "number" }, { key: "is_active", label: "Active (0 or 1)", kind: "toggle" }],
  variants: [{ key: "product_id", label: "Product ID", kind: "number", required: true }, { key: "name", label: "Option name / size", required: true }, { key: "sku", label: "SKU" }, { key: "regular_price", label: "Regular price (INR)", kind: "number", required: true }, { key: "sale_price", label: "Sale price (INR)", kind: "number" }, { key: "stock", label: "Stock quantity", kind: "number" }, { key: "image_url", label: "Image URL" }, { key: "is_active", label: "Active (0 or 1)", kind: "toggle" }, { key: "sort_order", label: "Sort order", kind: "number" }],
  pages: [{ key: "title", label: "Page title", required: true }, { key: "slug", label: "Slug", required: true }, { key: "content", label: "Page content", kind: "long" }, { key: "sections", label: "Page sections", kind: "sections" }, { key: "status", label: "Status" }, { key: "seo_title", label: "SEO title" }, { key: "seo_description", label: "SEO description" }, { key: "canonical_url", label: "Canonical URL" }, { key: "og_image", label: "Open Graph image URL" }, { key: "schema_json", label: "Schema JSON", kind: "json" }, { key: "noindex", label: "Noindex (0 or 1)", kind: "toggle" }, { key: "sort_order", label: "Sort order", kind: "number" }],
  posts: [{ key: "title", label: "Post title", required: true }, { key: "slug", label: "Slug", required: true }, { key: "excerpt", label: "Excerpt", kind: "long" }, { key: "content", label: "Post content", kind: "long" }, { key: "featured_image", label: "Featured image URL" }, { key: "status", label: "Status" }, { key: "published_at", label: "Publish date" }, { key: "category_ids", label: "Category IDs JSON", kind: "json" }, { key: "tag_ids", label: "Tag IDs JSON", kind: "json" }, { key: "seo_title", label: "SEO title" }, { key: "seo_description", label: "SEO description" }, { key: "canonical_url", label: "Canonical URL" }, { key: "noindex", label: "Noindex (0 or 1)", kind: "toggle" }],
  tags: [{ key: "name", label: "Tag name", required: true }, { key: "slug", label: "URL slug", required: true }, { key: "description", label: "Description", kind: "long" }, { key: "is_active", label: "Active (0 or 1)", kind: "toggle" }],
  "content-blocks": [{ key: "title", label: "Block title", required: true }, { key: "slug", label: "Block slug", required: true }, { key: "content", label: "Block content (plain text)", kind: "long", required: true }, { key: "status", label: "Status" }],
  "puja-items": [{ key: "name", label: "Item name", required: true }, { key: "category", label: "Category" }, { key: "unit", label: "Unit" }, { key: "price", label: "Price (INR)", kind: "number" }, { key: "default_quantity", label: "Default quantity", kind: "number" }, { key: "is_active", label: "Active (0 or 1)", kind: "toggle" }, { key: "sort_order", label: "Sort order", kind: "number" }],
  "puja-presets": [{ key: "name", label: "Preset name", required: true }, { key: "item_ids", label: "Item IDs JSON", kind: "json" }, { key: "is_active", label: "Active (0 or 1)", kind: "toggle" }, { key: "sort_order", label: "Sort order", kind: "number" }],
  users: [{ key: "name", label: "Full name", required: true }, { key: "email", label: "Email address", required: true }, { key: "password", label: "Temporary password (14+ characters)", kind: "password" }, { key: "role", label: "Role (admin, editor, staff)" }, { key: "is_active", label: "Active (0 or 1)", kind: "toggle" }],
  menus: [{ key: "name", label: "Menu name", required: true }, { key: "location", label: "Location", required: true }, { key: "items", label: "Menu items JSON", kind: "json" }],
  redirects: [{ key: "source_path", label: "Source path", required: true }, { key: "target_url", label: "Target URL", required: true }, { key: "status_code", label: "Status code", kind: "number" }, { key: "is_active", label: "Active (0 or 1)", kind: "toggle" }],
}

function titleCase(value: string) { return value.replaceAll("-", " ").replace(/\b\w/g, (letter) => letter.toUpperCase()) }
function displayValue(value: unknown) {
  if (value === null || value === undefined) return "—"
  if (typeof value === "object") return JSON.stringify(value)
  return String(value)
}

function LoginGate({ onLogin }: { onLogin: (user: ApiUser, csrfToken: string) => void }) {
  return <LoginForm onSignedIn={onLogin} />
}

type PageSection = Record<string, unknown> & { type: string; title?: string; subtitle?: string; content?: string; blockSlug?: string }

function PageSectionsEditor({ name, value }: { name: string; value: unknown }) {
  const [sections, setSections] = useState<PageSection[]>(() => Array.isArray(value) ? value.filter((item): item is PageSection => Boolean(item) && typeof item === "object" && !Array.isArray(item) && typeof (item as Record<string, unknown>).type === "string") : [])
  function update(index: number, patch: Partial<PageSection>) {
    setSections((current) => current.map((item, itemIndex) => itemIndex === index ? { ...item, ...patch } : item))
  }
  function move(index: number, direction: -1 | 1) {
    setSections((current) => {
      const next = [...current]
      const destination = index + direction
      if (destination < 0 || destination >= next.length) return current
      ;[next[index], next[destination]] = [next[destination], next[index]]
      return next
    })
  }
  function duplicate(index: number) {
    setSections((current) => [...current.slice(0, index + 1), { ...current[index] }, ...current.slice(index + 1)])
  }
  function addSection() {
    setSections((current) => [...current, { type: "text", title: "", content: "" }])
  }

  return <div className="flex flex-col gap-3 sm:col-span-2">
    <input type="hidden" name={name} value={JSON.stringify(sections)} />
    <div className="flex flex-wrap items-center justify-between gap-3"><p className="text-sm text-muted-foreground">Arrange existing storefront section types and edit their content.</p><Button type="button" variant="outline" onClick={addSection}>Add section</Button></div>
    {sections.length === 0 ? <p className="rounded-md border border-dashed p-4 text-sm text-muted-foreground">No page sections yet.</p> : sections.map((section, index) => <Card key={`${index}-${section.type}`}><CardContent className="grid gap-3 p-4 sm:grid-cols-2">
      <div className="flex flex-col gap-2"><Label htmlFor={`section-type-${index}`}>Section type</Label><select id={`section-type-${index}`} className="h-10 rounded-md border border-input bg-background px-3 text-sm" value={section.type} onChange={(event) => update(index, { type: event.target.value })}>{["text", "rich-text", "image", "button", "products", "bestsellers", "new-arrivals", "combos", "categories", "block"].map((type) => <option key={type} value={type}>{titleCase(type)}</option>)}</select></div>
      <div className="flex flex-col gap-2"><Label htmlFor={`section-title-${index}`}>Title</Label><Input id={`section-title-${index}`} value={typeof section.title === "string" ? section.title : ""} onChange={(event) => update(index, { title: event.target.value })} /></div>
      {["products", "bestsellers", "new-arrivals", "combos"].includes(section.type) ? <div className="flex flex-col gap-2 sm:col-span-2"><Label htmlFor={`section-subtitle-${index}`}>Subtitle</Label><Input id={`section-subtitle-${index}`} value={typeof section.subtitle === "string" ? section.subtitle : ""} onChange={(event) => update(index, { subtitle: event.target.value })} /></div> : null}
      {["text", "rich-text"].includes(section.type) ? <div className="flex flex-col gap-2 sm:col-span-2"><Label htmlFor={`section-content-${index}`}>Content</Label><Textarea id={`section-content-${index}`} value={typeof section.content === "string" ? section.content : ""} onChange={(event) => update(index, { content: event.target.value })} rows={4} /></div> : null}
      {section.type === "block" ? <div className="flex flex-col gap-2 sm:col-span-2"><Label htmlFor={`section-block-${index}`}>Reusable block slug</Label><Input id={`section-block-${index}`} value={typeof section.blockSlug === "string" ? section.blockSlug : ""} onChange={(event) => update(index, { blockSlug: event.target.value })} /></div> : null}
      {section.type === "image" ? <div className="grid gap-3 sm:col-span-2 sm:grid-cols-2"><div className="flex flex-col gap-2"><Label htmlFor={`section-image-${index}`}>Image URL</Label><Input id={`section-image-${index}`} value={typeof section.imageUrl === "string" ? section.imageUrl : ""} onChange={(event) => update(index, { imageUrl: event.target.value })} /></div><div className="flex flex-col gap-2"><Label htmlFor={`section-alt-${index}`}>Image alternative text</Label><Input id={`section-alt-${index}`} value={typeof section.alt === "string" ? section.alt : ""} onChange={(event) => update(index, { alt: event.target.value })} /></div></div> : null}
      {section.type === "button" ? <div className="grid gap-3 sm:col-span-2 sm:grid-cols-2"><div className="flex flex-col gap-2"><Label htmlFor={`section-label-${index}`}>Button label</Label><Input id={`section-label-${index}`} value={typeof section.label === "string" ? section.label : ""} onChange={(event) => update(index, { label: event.target.value })} /></div><div className="flex flex-col gap-2"><Label htmlFor={`section-href-${index}`}>Internal link</Label><Input id={`section-href-${index}`} value={typeof section.href === "string" ? section.href : ""} onChange={(event) => update(index, { href: event.target.value })} /></div></div> : null}
      <div className="flex flex-wrap gap-2 sm:col-span-2"><Button type="button" size="sm" variant="outline" aria-label={`Move section ${index + 1} up`} onClick={() => move(index, -1)} disabled={index === 0}>Move up</Button><Button type="button" size="sm" variant="outline" aria-label={`Move section ${index + 1} down`} onClick={() => move(index, 1)} disabled={index === sections.length - 1}>Move down</Button><Button type="button" size="sm" variant="outline" onClick={() => duplicate(index)}>Duplicate</Button><Button type="button" size="sm" variant="destructive" onClick={() => setSections((current) => current.filter((_, itemIndex) => itemIndex !== index))}>Remove</Button></div>
    </CardContent></Card>)}
  </div>
}

function RecordEditor({ section, record, csrfToken, onClose, onSaved }: {
  section: string; record: Row | null; csrfToken: string; onClose: () => void; onSaved: () => void
}) {
  const [error, setError] = useState("")
  const [pending, setPending] = useState(false)
  const editable = fields[section] ?? []

  async function save(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError("")
    const formData = new FormData(event.currentTarget)
    const payload: Record<string, unknown> = {}
    try {
      for (const field of editable) {
        const raw = formData.get(field.key)
        if (raw === null || raw === "") continue
        const value = String(raw)
        payload[field.key] = field.kind === "json" || field.kind === "sections" ? JSON.parse(value) : field.kind === "number" || field.kind === "toggle" ? Number(value) : value
      }
    } catch {
      setError("Check the JSON fields; one of them is not valid JSON.")
      return
    }
    setPending(true)
    try {
      await cmsRequest(`/admin/${section}${record?.id ? `/${record.id}` : ""}`, {
        method: record?.id ? "PATCH" : "POST",
        body: JSON.stringify(payload),
      }, csrfToken)
      onSaved()
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Unable to save this record")
    } finally {
      setPending(false)
    }
  }

  return (
    <Card className="mb-6 border-primary/30">
      <CardHeader className="flex flex-row items-center justify-between gap-4">
        <CardTitle>{record ? "Edit" : "Create"} {titleCase(section)}</CardTitle>
        <Button type="button" variant="ghost" onClick={onClose}>Close</Button>
      </CardHeader>
      <CardContent>
        <form onSubmit={save} className="grid gap-4 sm:grid-cols-2">
          {editable.map((field) => {
            const value = record?.[field.key]
            const initial = field.kind === "json" ? JSON.stringify(value ?? (field.key === "items" || field.key === "gallery" || field.key === "category_ids" || field.key === "tag_ids" ? [] : {}), null, 2) : value == null ? "" : String(value)
            return (
              <div key={field.key} className={`flex flex-col gap-2 ${field.kind === "long" || field.kind === "json" || field.kind === "sections" ? "sm:col-span-2" : ""}`}>
                {field.kind === "sections" ? <><Label>{field.label}</Label><PageSectionsEditor name={field.key} value={value} /></> : <><Label htmlFor={`field-${field.key}`}>{field.label}</Label>{field.kind === "long" || field.kind === "json" ? <Textarea id={`field-${field.key}`} name={field.key} defaultValue={initial} rows={field.kind === "json" ? 5 : 4} required={field.required} /> : <Input id={`field-${field.key}`} name={field.key} type={field.kind === "password" ? "password" : field.kind === "number" || field.kind === "toggle" ? "number" : "text"} autoComplete={field.kind === "password" ? "new-password" : undefined} min={field.kind === "number" || field.kind === "toggle" ? 0 : undefined} max={field.kind === "toggle" ? 1 : undefined} defaultValue={initial} required={field.required} />}</>}
              </div>
            )
          })}
          {error && <p role="alert" className="text-sm text-destructive sm:col-span-2">{error}</p>}
          <div className="flex gap-2 sm:col-span-2"><Button type="submit" disabled={pending}>{pending ? "Saving…" : "Save"}</Button><Button type="button" variant="outline" onClick={onClose}>Cancel</Button></div>
        </form>
      </CardContent>
    </Card>
  )
}

function SectionContent({ section, csrfToken, user }: { section: string; csrfToken: string; user: ApiUser }) {
  const { mutate } = useSWRConfig()
  const [editing, setEditing] = useState<Row | null | undefined>(undefined)
  const key = `/admin/${section}`
  const { data, error, isLoading } = useSWR<{ data: Row[] | Record<string, unknown> }>(key, (path: string) => cmsRequest<{ data: Row[] | Record<string, unknown> }>(path))
  const refresh = () => { setEditing(undefined); void mutate(key) }
  const rows = Array.isArray(data?.data) ? data.data : []

  async function updateOrder(row: Row, status: string) {
    try {
      await cmsRequest(`/admin/${section}/${row.id}/status`, { method: "PATCH", body: JSON.stringify({ status }) }, csrfToken)
      void mutate(key)
    } catch (cause) { window.alert(cause instanceof Error ? cause.message : "Order update failed") }
  }
  async function reviewPayment(row: Row, status: "verified" | "rejected") {
    const reason = status === "rejected" ? window.prompt("Reason for rejection (required)") : null
    if (status === "rejected" && !reason?.trim()) return
    try {
      await cmsRequest(`/admin/payments/${row.id}/verify`, { method: "POST", body: JSON.stringify({ status, ...(reason ? { reason } : {}) }) }, csrfToken)
      void mutate(key)
    } catch (cause) { window.alert(cause instanceof Error ? cause.message : "Payment review failed") }
  }
  async function collectCodPayment(row: Row) {
    if (!window.confirm(`Confirm that payment for ${displayValue(row.order_number)} was physically collected?`)) return
    try {
      await cmsRequest(`/admin/payments/${row.id}/collect`, { method: "POST" }, csrfToken)
      void mutate(key)
    } catch (cause) { window.alert(cause instanceof Error ? cause.message : "Payment collection could not be recorded") }
  }

  async function remove(row: Row) {
    if (!window.confirm(`Delete this ${titleCase(section).toLowerCase()} record? This cannot be undone.`)) return
    try {
      await cmsRequest(`/admin/${section}/${row.id}`, { method: "DELETE" }, csrfToken)
      void mutate(key)
    } catch (cause) { window.alert(cause instanceof Error ? cause.message : "Delete failed") }
  }

  if (section === "overview" || section === "reports") {
    const value = data?.data && !Array.isArray(data.data) ? data.data : {}
    const report = value as Record<string, unknown>
    const metrics = section === "overview" ? report : { ...((report.summary as Record<string, unknown> | undefined) ?? {}), ...((report.seo as Record<string, unknown> | undefined) ?? {}) }
    return <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">{Object.entries(metrics ?? {}).map(([name, count]) => <Card key={name}><CardHeader className="pb-2"><CardTitle className="text-sm font-medium text-muted-foreground">{titleCase(name)}</CardTitle></CardHeader><CardContent><p className="text-2xl font-semibold">{displayValue(count)}</p></CardContent></Card>)}</div>
  }

  if (section === "settings") {
    return <SettingsEditor settings={data?.data as Record<string, unknown> | undefined} csrfToken={csrfToken} onSaved={() => void mutate(key)} />
  }
  if (section === "media") return <MediaLibrary csrfToken={csrfToken} role={user.role} />
  const headers = rows.length ? Object.keys(rows[0]).filter((key) => key !== "password_hash" && key !== "ip_address") : []
  return (
    <>
      {editing !== undefined && fields[section] && <RecordEditor section={section} record={editing} csrfToken={csrfToken} onClose={() => setEditing(undefined)} onSaved={refresh} />}
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-muted-foreground">{rows.length} records shown · permission-checked by the PHP API</p>
        {fields[section] && <Button onClick={() => setEditing(null)}>Create {titleCase(section.slice(0, -1))}</Button>}
      </div>
      <Card className="overflow-hidden">
        {isLoading ? <CardContent className="py-10 text-sm text-muted-foreground">Loading…</CardContent> : error ? <CardContent className="py-10 text-sm text-destructive">{error.message}</CardContent> : rows.length === 0 ? <CardContent className="py-10 text-sm text-muted-foreground">No records yet.</CardContent> : <div className="overflow-x-auto"><Table><TableHeader><TableRow>{headers.map((header) => <TableHead key={header}>{titleCase(header)}</TableHead>)}{["orders", "puja-requests", "payments"].includes(section) && <TableHead>Actions</TableHead>}{fields[section] && <TableHead>Manage</TableHead>}</TableRow></TableHeader><TableBody>{rows.map((row, index) => <TableRow key={String(row.id ?? index)}>{headers.map((header) => <TableCell key={header} className="max-w-64 truncate">{section === "payments" && header === "screenshot_media_id" && Number(row[header]) > 0 ? <a className="font-medium text-primary underline-offset-4 hover:underline" href={`${cmsApiBase}/admin/media/${row[header]}/file`} target="_blank" rel="noopener noreferrer">View evidence</a> : displayValue(row[header])}</TableCell>)}{["orders", "puja-requests"].includes(section) && <TableCell><select aria-label={`Set status for ${section === "orders" ? "order" : "Puja request"} ${displayValue(row.order_number ?? row.request_number)}`} className="h-9 rounded-md border border-input bg-background px-2 text-sm" value={String(row.order_status ?? "new")} onChange={(event) => updateOrder(row, event.target.value)}>{["new", "confirmed", "processing", "shipped", "delivered", "completed", "cancelled"].map((status) => <option key={status} value={status}>{titleCase(status)}</option>)}</select></TableCell>}{section === "payments" && <TableCell><div className="flex gap-2">{row.status === "submitted" && <><Button size="sm" onClick={() => reviewPayment(row, "verified")}>Verify</Button><Button size="sm" variant="outline" onClick={() => reviewPayment(row, "rejected")}>Reject</Button></>}{row.method === "cod" && row.status === "unpaid" && <Button size="sm" variant="outline" onClick={() => void collectCodPayment(row)}>Record collected</Button>}</div></TableCell>}{fields[section] && <TableCell><div className="flex gap-2"><Button size="sm" variant="outline" onClick={() => setEditing(row)}>Edit</Button><Button size="sm" variant="destructive" onClick={() => void remove(row)}>Delete</Button></div></TableCell>}</TableRow>)}</TableBody></Table></div>}
      </Card>
    </>
  )
}

function SettingsEditor({ settings, csrfToken, onSaved }: { settings?: Record<string, unknown>; csrfToken: string; onSaved: () => void }) {
  const [value, setValue] = useState("")
  const [error, setError] = useState("")
  const [notice, setNotice] = useState("")
  const [pending, setPending] = useState(false)
  const current = value || JSON.stringify(settings ?? {}, null, 2)
  async function save() {
    setError(""); setNotice("")
    let parsed: Record<string, unknown>
    try { parsed = JSON.parse(current) } catch { setError("Settings must be a valid JSON object."); return }
    if (!parsed || Array.isArray(parsed) || typeof parsed !== "object") { setError("Settings must be a JSON object."); return }
    setPending(true)
    try {
      await cmsRequest("/admin/settings", { method: "PATCH", body: JSON.stringify(parsed) }, csrfToken)
      setNotice("Settings saved."); setValue(""); onSaved()
    } catch (cause) { setError(cause instanceof Error ? cause.message : "Unable to save settings") } finally { setPending(false) }
  }
  return <Card><CardHeader><CardTitle>Store settings</CardTitle></CardHeader><CardContent className="flex flex-col gap-4"><Label htmlFor="settings-json">Brand, contact, menu, SEO, payment and shipping values</Label><Textarea id="settings-json" className="min-h-96 font-mono text-xs" value={current} onChange={(event) => setValue(event.target.value)} spellCheck={false} />{error && <p role="alert" className="text-sm text-destructive">{error}</p>}{notice && <p role="status" className="text-sm text-primary">{notice}</p>}<Button className="w-fit" onClick={() => void save()} disabled={pending}>{pending ? "Saving…" : "Save settings"}</Button></CardContent></Card>
}

function BackupManager({ csrfToken }: { csrfToken: string }) {
  const [pending, setPending] = useState(false)
  const [error, setError] = useState("")
  const [notice, setNotice] = useState("")

  async function downloadBackup() {
    setPending(true); setError(""); setNotice("")
    try {
      const response = await fetch(`${cmsApiBase}/admin/backups`, { credentials: "include" })
      if (!response.ok) {
        const payload = await response.json().catch(() => ({})) as { error?: string }
        throw new Error(payload.error || "Backup download failed")
      }
      const blob = await response.blob()
      const objectUrl = URL.createObjectURL(blob)
      const link = document.createElement("a")
      link.href = objectUrl
      link.download = response.headers.get("content-disposition")?.match(/filename="([^"]+)"/)?.[1] || "rudranjali-backup.json"
      link.click()
      URL.revokeObjectURL(objectUrl)
      setNotice("Backup downloaded. Store it somewhere private and secure.")
    } catch (cause) { setError(cause instanceof Error ? cause.message : "Backup download failed") }
    finally { setPending(false) }
  }

  async function restoreBackup(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); setError(""); setNotice("")
    const form = event.currentTarget
    const file = new FormData(form).get("backup")
    if (!(file instanceof File) || file.size < 2 || file.size > 10 * 1024 * 1024) { setError("Choose a backup file smaller than 10 MB."); return }
    if (!window.confirm("This permanently replaces database records with this backup. Only continue if you have verified the file and intentionally want to restore it.")) return
    setPending(true)
    try {
      const body = new FormData()
      body.set("backup", file)
      const response = await fetch(`${cmsApiBase}/admin/backups/restore`, { method: "POST", credentials: "include", headers: { "X-CSRF-Token": csrfToken }, body })
      const payload = await response.json() as { error?: string; message?: string }
      if (!response.ok) throw new Error(payload.error || "Restore failed")
      setNotice(payload.message || "Backup restored.")
      form.reset()
    } catch (cause) { setError(cause instanceof Error ? cause.message : "Restore failed") }
    finally { setPending(false) }
  }

  return <div className="grid gap-4 xl:grid-cols-2">
    <Card><CardHeader><CardTitle>Download database backup</CardTitle></CardHeader><CardContent className="flex flex-col gap-4">
      <p className="text-sm leading-relaxed text-muted-foreground">Exports the current database records as a JSON file. Customer, order, payment and staff records are included; keep the download private.</p>
      <Button className="w-fit" onClick={() => void downloadBackup()} disabled={pending}>{pending ? "Working…" : "Download backup"}</Button>
    </CardContent></Card>
    <Card><CardHeader><CardTitle>Restore database backup</CardTitle></CardHeader><CardContent>
      <form onSubmit={(event) => void restoreBackup(event)} className="flex flex-col gap-4">
        <p className="text-sm leading-relaxed text-muted-foreground">Restore accepts a matching backup generated by this application (maximum 10 MB). It replaces database records and cannot be undone.</p>
        <Label htmlFor="database-backup">Backup JSON file</Label><Input id="database-backup" name="backup" type="file" accept=".json,application/json" required disabled={pending} />
        <Button type="submit" variant="destructive" className="w-fit" disabled={pending}>{pending ? "Restoring…" : "Restore backup"}</Button>
      </form>
    </CardContent></Card>
    {error && <p role="alert" className="text-sm text-destructive xl:col-span-2">{error}</p>}{notice && <p role="status" className="text-sm text-primary xl:col-span-2">{notice}</p>}
  </div>
}

export function AdminDashboard() {
  const [section, setSection] = useState("overview")
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false)
  const { mutate } = useSWRConfig()
  const { data: session, error, isLoading } = useSWR<ApiSession>(cmsApiBase ? "/auth/me" : null, (path: string) => cmsRequest<ApiSession>(path))
  const user = session?.user
  const csrfToken = session?.csrfToken || ""
  const visibleSections = sections.filter((item) => !item.roles || (user && item.roles.includes(user.role)))

  if (!cmsApiBase) return <main className="mx-auto max-w-2xl px-4 py-16"><Card><CardHeader><CardTitle>Connect the CMS API</CardTitle></CardHeader><CardContent><p className="text-sm leading-6 text-muted-foreground">Set <code className="rounded bg-muted px-1 py-0.5">NEXT_PUBLIC_CMS_API_URL</code> to the backend API root (for example, <code className="rounded bg-muted px-1 py-0.5">http://127.0.0.1:8080/api/v1</code>) and restart the Next.js development service.</p></CardContent></Card></main>
  if (isLoading) return <main className="mx-auto max-w-xl px-4 py-16 text-sm text-muted-foreground">Checking your admin session…</main>
  if (!user || error) return <LoginGate onLogin={(signedInUser, token) => { void mutate("/auth/me", { user: signedInUser, csrfToken: token }, false) }} />

  async function signOut() {
    try { await cmsRequest("/auth/logout", { method: "POST" }, csrfToken); await mutate("/auth/me", { user: null, csrfToken: null }, false) } catch { window.location.reload() }
  }

  return (
    <div className="min-h-screen bg-muted/30">
      <header className="sticky top-0 z-20 border-b bg-background/95 backdrop-blur">
        <div className="mx-auto flex max-w-screen-2xl items-center justify-between gap-4 px-4 py-3 md:px-6">
          <div><p className="text-xs font-medium uppercase tracking-[0.18em] text-primary">Rudranjali Store</p><h1 className="text-lg font-semibold">Store control room</h1></div>
          <div className="flex items-center gap-3"><span className="hidden text-sm text-muted-foreground sm:block">{user.name} · {titleCase(user.role)}</span><Button variant="outline" size="sm" onClick={() => void signOut()}><LogOut data-icon="inline-start" />Sign out</Button><Button variant="outline" size="icon" className="md:hidden" aria-label="Toggle navigation" aria-expanded={mobileMenuOpen} onClick={() => setMobileMenuOpen((open) => !open)}><Menu /></Button></div>
        </div>
      </header>
      <div className="mx-auto flex max-w-screen-2xl flex-col gap-6 px-4 py-6 md:flex-row md:px-6">
        <aside className={`${mobileMenuOpen ? "block" : "hidden"} w-full shrink-0 md:block md:w-56`} aria-label="Admin navigation">
          <nav className="flex flex-col gap-1 rounded-lg border bg-background p-2">{visibleSections.map((item) => { const Icon = item.icon; return <Button key={item.key} variant={section === item.key ? "secondary" : "ghost"} className="justify-start" onClick={() => { setSection(item.key); setMobileMenuOpen(false) }}><Icon data-icon="inline-start" />{item.label}</Button> })}</nav>
        </aside>
        <main className="min-w-0 flex-1" aria-live="polite">
          <div className="mb-5 flex items-end justify-between gap-4"><div><p className="text-sm text-muted-foreground">Administration / {titleCase(section)}</p><h2 className="mt-1 text-2xl font-semibold tracking-tight">{section === "overview" ? "Good day" : titleCase(section)}</h2></div></div>
          <Separator className="mb-5" />
          {section === "backups" ? <BackupManager csrfToken={csrfToken} /> : <SectionContent key={section} section={section} csrfToken={csrfToken} user={user} />}
        </main>
      </div>
    </div>
  )
}
