import { NextResponse, type NextRequest } from "next/server"

type CmsRedirect = { source_path: string; target_url: string; status_code: number }

const cmsApiUrl = (process.env.CMS_API_URL || process.env.NEXT_PUBLIC_CMS_API_URL || "").replace(/\/$/, "")
const redirectStatuses = new Set([301, 302, 307, 308])

export async function proxy(request: NextRequest) {
  const pathname = request.nextUrl.pathname
  if (!cmsApiUrl || request.method !== "GET" && request.method !== "HEAD" || pathname === "/admin" || pathname.startsWith("/admin/") || pathname.startsWith("/api/") || pathname.startsWith("/_next/")) {
    return NextResponse.next()
  }

  try {
    const response = await fetch(`${cmsApiUrl}/public/redirects`, {
      next: { revalidate: 60, tags: ["cms-redirects"] },
      signal: AbortSignal.timeout(1500),
    })
    if (!response.ok) return NextResponse.next()

    const payload = await response.json() as { data?: CmsRedirect[] }
    const redirect = Array.isArray(payload.data) ? payload.data.find((entry) => entry.source_path === pathname) : undefined
    if (!redirect || !redirectStatuses.has(Number(redirect.status_code))) return NextResponse.next()

    const destination = new URL(redirect.target_url, request.url)
    if (!new Set(["http:", "https:"]).has(destination.protocol)) return NextResponse.next()
    return NextResponse.redirect(destination, Number(redirect.status_code) as 301 | 302 | 307 | 308)
  } catch {
    return NextResponse.next()
  }
}

export const config = { matcher: ["/:path*"] }
