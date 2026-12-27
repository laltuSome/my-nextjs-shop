const apiOrigin = process.env.NEXT_PUBLIC_API_BASE_URL
  ? new URL(process.env.NEXT_PUBLIC_API_BASE_URL).origin
  : ""

export function shouldUnoptimizeImage(src: string): boolean {
  if (!/^https?:\/\//i.test(src)) return false
  if (apiOrigin === "") return true

  try {
    const imageUrl = new URL(src)
    const localHost = ["localhost", "127.0.0.1", "[::1]"].includes(imageUrl.hostname.toLowerCase())
    return localHost || imageUrl.origin !== apiOrigin
  } catch {
    return true
  }
}
