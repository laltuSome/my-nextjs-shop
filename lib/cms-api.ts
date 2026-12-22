export const cmsApiBase = (process.env.NEXT_PUBLIC_CMS_API_URL || "").replace(/\/$/, "")

export type ApiUser = { id: number; name: string; email: string; role: "owner" | "admin" | "editor" | "staff" }
export type ApiSession = { user: ApiUser | null; csrfToken: string | null }
export type ApiError = Error & { status?: number }

export async function cmsRequest<T>(path: string, init: RequestInit = {}, csrfToken?: string | null): Promise<T> {
  if (!cmsApiBase) throw new Error("Set NEXT_PUBLIC_CMS_API_URL to connect the PHP CMS API.")
  const headers = new Headers(init.headers)
  if (init.body && !(init.body instanceof FormData) && !headers.has("Content-Type")) headers.set("Content-Type", "application/json")
  if (csrfToken) headers.set("X-CSRF-Token", csrfToken)
  const response = await fetch(`${cmsApiBase}${path.startsWith("/") ? path : `/${path}`}`, {
    ...init,
    headers,
    credentials: "include",
    cache: "no-store",
  })
  const payload = await response.json().catch(() => ({}))
  if (!response.ok) {
    const error = new Error(typeof payload.error === "string" ? payload.error : `Request failed (${response.status})`) as ApiError
    error.status = response.status
    throw error
  }
  return payload as T
}
