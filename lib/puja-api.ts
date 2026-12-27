const apiBaseUrl = process.env.NEXT_PUBLIC_API_BASE_URL?.replace(/\/$/, "")

export interface PujaItemRecord {
  id: number
  slug: string
  name: string
  bengaliName?: string | null
  category: string
  unit: string
  quantity: number
  units: string[]
}

export interface PujaPresetRecord {
  name: string
  slug: string
  items: string[]
}

export async function getPujaCatalog(): Promise<{ items: PujaItemRecord[]; presets: PujaPresetRecord[] }> {
  if (!apiBaseUrl) return { items: [], presets: [] }
  try {
    const [itemsResponse, presetsResponse] = await Promise.all([
      fetch(`${apiBaseUrl}/puja-items`, { next: { revalidate: 60 } }),
      fetch(`${apiBaseUrl}/puja-presets`, { next: { revalidate: 60 } }),
    ])
    if (!itemsResponse.ok || !presetsResponse.ok) return { items: [], presets: [] }
    const [items, presets] = await Promise.all([itemsResponse.json(), presetsResponse.json()])
    return {
      items: Array.isArray(items.items) ? items.items : [],
      presets: Array.isArray(presets.presets) ? presets.presets : [],
    }
  } catch {
    return { items: [], presets: [] }
  }
}
