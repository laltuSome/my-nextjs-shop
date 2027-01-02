/** @type {import('next').NextConfig} */
const apiBaseUrl = new URL(
  process.env.NEXT_PUBLIC_API_BASE_URL || 'http://localhost/rudranjali-api',
)

const nextConfig = {
  typescript: {
    ignoreBuildErrors: true,
  },
  images: {
    remotePatterns: [
      {
        protocol: apiBaseUrl.protocol.replace(':', ''),
        hostname: apiBaseUrl.hostname,
        port: apiBaseUrl.port,
        pathname: '/**',
      },
      {
        protocol: 'https',
        hostname: 'bhaktistore.sajadvertising.com',
        pathname: '/wp-content/**',
      },
    ],
  },
}

export default nextConfig
