const DEFAULT_API_BASE_URL = "http://localhost/rudranjali-api"

export const API_BASE_URL = (
  process.env.NEXT_PUBLIC_API_BASE_URL || DEFAULT_API_BASE_URL
).replace(/\/+$/, "")

export function apiUrl(path: string): string {
  return `${API_BASE_URL}/${path.replace(/^\/+/, "")}`
}

export function apiAssetUrl(assetUrl?: string | null): string {
  if (!assetUrl) return ""

  try {
    return new URL(assetUrl, `${API_BASE_URL}/`).toString()
  } catch {
    return assetUrl
  }
}
