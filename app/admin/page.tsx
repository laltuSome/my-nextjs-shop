import type { Metadata } from "next"
import { AdminDashboard } from "@/components/admin/admin-dashboard"
import { getStoreSettings } from "@/lib/store-settings"

export async function generateMetadata(): Promise<Metadata> {
  const settings = await getStoreSettings()
  return { title: `Store Admin | ${settings.websiteName}`, robots: { index: false, follow: false } }
}

export default function AdminPage() {
  return <div data-admin-root><AdminDashboard /></div>
}
