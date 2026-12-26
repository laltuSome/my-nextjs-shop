import PujaFardoClient from "@/components/puja-fardo-client"
import { getPujaCatalog } from "@/lib/puja-api"

export default async function PujaFardoPage() {
  const catalog = await getPujaCatalog()
  return <PujaFardoClient masterItems={catalog.items} presets={catalog.presets} />
}
