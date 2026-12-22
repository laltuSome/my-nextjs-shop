import { timingSafeEqual } from "node:crypto"
import { revalidateTag } from "next/cache"

export const runtime = "nodejs"

const allowedTags = new Set([
  "store-settings",
  "cms-products",
  "cms-categories",
  "cms-pages",
  "cms-posts",
  "cms-tags",
  "cms-content-blocks",
  "cms-redirects",
  "cms-puja-items",
  "cms-puja-presets",
])

function matchesSecret(candidate: string, expected: string): boolean {
  const candidateBytes = Buffer.from(candidate)
  const expectedBytes = Buffer.from(expected)
  return candidateBytes.length === expectedBytes.length && timingSafeEqual(candidateBytes, expectedBytes)
}

export async function POST(request: Request) {
  const secret = process.env.REVALIDATE_SECRET
  if (!secret) return Response.json({ error: "Revalidation is not configured" }, { status: 503 })

  const authorization = request.headers.get("authorization") || ""
  const candidate = authorization.startsWith("Bearer ") ? authorization.slice(7) : ""
  if (!candidate || !matchesSecret(candidate, secret)) {
    return Response.json({ error: "Unauthorized" }, { status: 401 })
  }

  let body: unknown
  try {
    body = await request.json()
  } catch {
    return Response.json({ error: "Expected a JSON object" }, { status: 400 })
  }
  if (!body || typeof body !== "object" || !("tags" in body) || !Array.isArray(body.tags) || body.tags.length > allowedTags.size) {
    return Response.json({ error: "Invalid cache tags" }, { status: 422 })
  }

  const tags = [...new Set(body.tags)]
  if (tags.some((tag) => typeof tag !== "string" || !allowedTags.has(tag))) {
    return Response.json({ error: "Unsupported cache tag" }, { status: 422 })
  }

  for (const tag of tags) revalidateTag(tag, "max")
  return Response.json({ revalidated: tags })
}
