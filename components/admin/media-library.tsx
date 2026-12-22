"use client"

import { useState } from "react"
import Image from "next/image"
import useSWR from "swr"
import { Grid2X2, List, Search, Trash2, Upload } from "lucide-react"
import { Button } from "@/components/ui/button"
import { Card, CardContent } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Textarea } from "@/components/ui/textarea"
import { cmsRequest } from "@/lib/cms-api"

type MediaItem = {
  id: number
  file_name: string
  url: string
  thumbnail_url: string | null
  mime_type: string
  file_size: number
  width: number | null
  height: number | null
  alt_text: string | null
  title: string | null
  description: string | null
  created_at: string
}

const buckets = ["products", "pages", "posts", "blog", "puja", "logos"] as const

function MediaMetadata({ item, onSaved }: { item: MediaItem; onSaved: () => void }) {
  const [altText, setAltText] = useState(item.alt_text ?? "")
  const [title, setTitle] = useState(item.title ?? "")
  const [description, setDescription] = useState(item.description ?? "")
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState("")

  async function save() {
    setBusy(true)
    setMessage("")
    try {
      await cmsRequest(`/admin/media/${item.id}`, {
        method: "PATCH",
        body: JSON.stringify({ alt_text: altText, title, description }),
      })
      setMessage("Saved")
      onSaved()
    } catch (cause) {
      setMessage(cause instanceof Error ? cause.message : "Metadata could not be saved")
    } finally {
      setBusy(false)
    }
  }

  return <details className="border-t p-3">
    <summary className="cursor-pointer text-sm font-medium">Edit image details</summary>
    <div className="mt-3 flex flex-col gap-3">
      <label className="flex flex-col gap-1 text-sm">Alt text<Input value={altText} maxLength={500} onChange={(event) => setAltText(event.target.value)} /></label>
      <label className="flex flex-col gap-1 text-sm">Title<Input value={title} maxLength={240} onChange={(event) => setTitle(event.target.value)} /></label>
      <label className="flex flex-col gap-1 text-sm">Description<Textarea value={description} maxLength={4000} rows={3} onChange={(event) => setDescription(event.target.value)} /></label>
      {message && <p role="status" className="text-xs text-muted-foreground">{message}</p>}
      <Button size="sm" onClick={() => void save()} disabled={busy}>{busy ? "Saving…" : "Save details"}</Button>
    </div>
  </details>
}

export function MediaLibrary({ csrfToken, role }: { csrfToken: string; role: string }) {
  const [bucket, setBucket] = useState<(typeof buckets)[number]>("products")
  const [query, setQuery] = useState("")
  const [files, setFiles] = useState<File[]>([])
  const [layout, setLayout] = useState<"grid" | "list">("grid")
  const [errorMessage, setErrorMessage] = useState("")
  const [notice, setNotice] = useState("")
  const [busy, setBusy] = useState(false)
  const key = `/admin/media?bucket=${bucket}`
  const { data, error, isLoading, mutate } = useSWR<{ data: MediaItem[] }>(key, (path: string) => cmsRequest<{ data: MediaItem[] }>(path))
  const items = (data?.data ?? []).filter((item) => `${item.file_name} ${item.title ?? ""} ${item.alt_text ?? ""}`.toLowerCase().includes(query.trim().toLowerCase()))
  const mayDelete = role === "owner" || role === "admin"

  async function uploadFiles() {
    if (!files.length || busy) return
    if (files.some((file) => file.size > 10 * 1024 * 1024)) {
      setErrorMessage("Each image must be 10 MB or smaller.")
      return
    }
    setBusy(true)
    setErrorMessage("")
    setNotice("")
    try {
      for (const file of files) {
        const form = new FormData()
        form.set("bucket", bucket)
        form.set("image", file)
        form.set("title", file.name.replace(/\.[^.]+$/, ""))
        await cmsRequest("/admin/media", { method: "POST", body: form }, csrfToken)
      }
      setFiles([])
      setNotice(`${files.length} image${files.length === 1 ? "" : "s"} uploaded and optimized.`)
      await mutate()
    } catch (cause) {
      setErrorMessage(cause instanceof Error ? cause.message : "One or more images could not be uploaded.")
      await mutate()
    } finally {
      setBusy(false)
    }
  }

  async function replace(item: MediaItem, file: File | undefined) {
    if (!file) return
    if (file.size > 10 * 1024 * 1024) return setErrorMessage("Each image must be 10 MB or smaller.")
    setBusy(true)
    setErrorMessage("")
    setNotice("")
    try {
      const form = new FormData()
      form.set("image", file)
      await cmsRequest(`/admin/media/${item.id}/replace`, { method: "POST", body: form }, csrfToken)
      setNotice(`${item.file_name} was replaced. Existing page references continue to work.`)
      await mutate()
    } catch (cause) {
      setErrorMessage(cause instanceof Error ? cause.message : "The image could not be replaced.")
    } finally {
      setBusy(false)
    }
  }

  async function remove(item: MediaItem) {
    if (!mayDelete || !window.confirm(`Remove ${item.file_name} from the media library?`)) return
    try {
      await cmsRequest(`/admin/media/${item.id}`, { method: "DELETE" }, csrfToken)
      await mutate()
    } catch (cause) {
      setErrorMessage(cause instanceof Error ? cause.message : "Image could not be removed.")
    }
  }

  return <div className="flex flex-col gap-5">
    <Card><CardContent className="flex flex-col gap-4 p-5">
      <div className="flex flex-wrap items-end gap-4">
        <div className="flex min-w-48 flex-col gap-2"><Label htmlFor="media-bucket">Library folder</Label><select id="media-bucket" value={bucket} onChange={(event) => setBucket(event.target.value as (typeof buckets)[number])} className="h-10 rounded-md border border-input bg-background px-3 text-sm">{buckets.map((entry) => <option key={entry} value={entry}>{entry[0].toUpperCase() + entry.slice(1)}</option>)}</select></div>
        <div className="flex min-w-56 flex-1 flex-col gap-2"><Label htmlFor="media-files">Upload images</Label><Input id="media-files" type="file" accept="image/jpeg,image/png,image/webp,image/avif" multiple onChange={(event) => setFiles(Array.from(event.target.files ?? []))} /></div>
        <Button onClick={() => void uploadFiles()} disabled={!files.length || busy}><Upload data-icon="inline-start" />{busy ? "Uploading…" : `Upload ${files.length || "images"}`}</Button>
      </div>
      <p className="text-xs leading-relaxed text-muted-foreground">Images are validated and converted to WebP by the PHP media service. Add descriptive alt text after upload.</p>
      {errorMessage && <p role="alert" className="text-sm text-destructive">{errorMessage}</p>}
      {notice && <p role="status" className="text-sm text-primary">{notice}</p>}
    </CardContent></Card>

    <div className="flex flex-wrap items-center justify-between gap-3">
      <div className="relative w-full max-w-sm"><Label htmlFor="media-search" className="sr-only">Search media</Label><Input id="media-search" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search filename or image details" className="pr-10" /><Search aria-hidden="true" className="absolute right-3 top-3 size-4 text-muted-foreground" /></div>
      <div className="flex items-center gap-2" aria-label="Media view">
        <Button variant={layout === "grid" ? "default" : "outline"} size="icon" aria-label="Grid view" aria-pressed={layout === "grid"} onClick={() => setLayout("grid")}><Grid2X2 /></Button>
        <Button variant={layout === "list" ? "default" : "outline"} size="icon" aria-label="List view" aria-pressed={layout === "list"} onClick={() => setLayout("list")}><List /></Button>
      </div>
    </div>

    {isLoading ? <p className="py-8 text-sm text-muted-foreground">Loading media…</p> : error ? <p role="alert" className="py-8 text-sm text-destructive">{error.message}</p> : items.length === 0 ? <Card><CardContent className="py-12 text-center text-sm text-muted-foreground">No media matches this folder and search.</CardContent></Card> :
      <div className={layout === "grid" ? "grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" : "flex flex-col gap-3"}>
        {items.map((item) => <Card key={item.id} className={layout === "list" ? "flex overflow-hidden" : "overflow-hidden"}>
          <div className={layout === "list" ? "relative aspect-square w-28 shrink-0 bg-muted" : "relative aspect-[4/3] bg-muted"}>
            <Image src={item.thumbnail_url || item.url} alt={item.alt_text || item.title || item.file_name} fill sizes={layout === "grid" ? "(max-width: 768px) 50vw, 25vw" : "112px"} unoptimized className="object-cover" />
          </div>
          <div className="min-w-0 flex-1">
            <div className="flex items-start justify-between gap-2 p-3">
              <div className="min-w-0"><p className="truncate text-sm font-medium">{item.title || item.file_name}</p><p className="text-xs text-muted-foreground">{Math.round(item.file_size / 1024)} KB{item.width && item.height ? ` · ${item.width} × ${item.height}` : ""}</p></div>
              <div className="flex shrink-0 items-center gap-1">
                <Button asChild variant="outline" size="sm"><label htmlFor={`replace-${item.id}`} className={`cursor-pointer ${busy ? "pointer-events-none opacity-50" : ""}`}>Replace</label></Button>
                <Input id={`replace-${item.id}`} type="file" accept="image/jpeg,image/png,image/webp,image/avif" className="sr-only" aria-label={`Replace ${item.file_name}`} onChange={(event) => { void replace(item, event.target.files?.[0]); event.target.value = "" }} />
                {mayDelete && <Button variant="ghost" size="icon" aria-label={`Remove ${item.file_name}`} onClick={() => void remove(item)}><Trash2 className="size-4" /></Button>}
              </div>
            </div>
            <MediaMetadata item={item} onSaved={() => void mutate()} />
          </div>
        </Card>)}
      </div>}
  </div>
}
