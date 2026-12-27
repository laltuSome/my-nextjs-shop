/** @type {import('next').NextConfig} */
const apiBaseUrl = process.env.NEXT_PUBLIC_API_BASE_URL
const apiImageUrl = apiBaseUrl ? new URL(apiBaseUrl) : null

const nextConfig = {
  async headers() {
    return [{
      source: '/:path*',
      headers: [
        { key: 'X-Content-Type-Options', value: 'nosniff' },
        { key: 'Referrer-Policy', value: 'strict-origin-when-cross-origin' },
        { key: 'Strict-Transport-Security', value: 'max-age=63072000' },
      ],
    }]
  },
  typescript: {
    ignoreBuildErrors: true,
  },
  images: {
    formats: ["image/avif", "image/webp"],
    remotePatterns: apiImageUrl ? [{
      protocol: apiImageUrl.protocol.slice(0, -1),
      hostname: apiImageUrl.hostname,
      port: apiImageUrl.port,
      pathname: "/**",
    }] : [],
  },
}

export default nextConfig
