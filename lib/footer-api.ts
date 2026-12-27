export interface FooterSettings {
  storeName: string
  brandTagline: string
  storeAddress: string
  mapsUrl: string
  phone: string
  whatsapp: string
  whatsappLabel: string
  email: string
  businessHours: string
  businessHoursLabel: string
  mapsLabel: string
  logoUrl: string
  description: string
  copyrightText: string
  storeNameEnabled: boolean
  brandTaglineEnabled: boolean
  addressEnabled: boolean
  mapsEnabled: boolean
  phoneEnabled: boolean
  whatsappEnabled: boolean
  emailEnabled: boolean
  businessHoursEnabled: boolean
  logoEnabled: boolean
  descriptionEnabled: boolean
  copyrightEnabled: boolean
}

export interface FooterItem {
  id: number
  label: string
  url: string
  imageUrl: string
}

export interface FooterSection {
  id: number
  title: string
  kind: "links" | "support" | "social" | "payment" | "information" | "custom"
  placement: "main" | "bottom"
  items: FooterItem[]
}

export interface FooterContent {
  settings: FooterSettings | null
  sections: FooterSection[]
}

const apiBaseUrl = process.env.NEXT_PUBLIC_API_BASE_URL?.replace(/\/$/, "")
const footerKinds = ["links", "support", "social", "payment", "information", "custom"] as const

const emptyFooter: FooterContent = { settings: null, sections: [] }

function isRecord(value: unknown): value is Record<string, unknown> {
  return Boolean(value) && typeof value === "object" && !Array.isArray(value)
}

function stringValue(value: unknown): string {
  return typeof value === "string" ? value : ""
}

function isFooterKind(value: unknown): value is FooterSection["kind"] {
  return footerKinds.some((kind) => kind === value)
}

function mapSettings(value: unknown): FooterSettings | null {
  if (!isRecord(value)) return null
  const flag = (name: keyof FooterSettings) => value[name] === true || value[name] === 1
  return {
    storeName: stringValue(value.storeName),
    brandTagline: stringValue(value.brandTagline),
    storeAddress: stringValue(value.storeAddress),
    mapsUrl: stringValue(value.mapsUrl),
    phone: stringValue(value.phone),
    whatsapp: stringValue(value.whatsapp),
    whatsappLabel: stringValue(value.whatsappLabel),
    email: stringValue(value.email),
    businessHours: stringValue(value.businessHours),
    businessHoursLabel: stringValue(value.businessHoursLabel),
    mapsLabel: stringValue(value.mapsLabel),
    logoUrl: stringValue(value.logoUrl),
    description: stringValue(value.description),
    copyrightText: stringValue(value.copyrightText),
    storeNameEnabled: flag("storeNameEnabled"),
    brandTaglineEnabled: flag("brandTaglineEnabled"),
    addressEnabled: flag("addressEnabled"),
    mapsEnabled: flag("mapsEnabled"),
    phoneEnabled: flag("phoneEnabled"),
    whatsappEnabled: flag("whatsappEnabled"),
    emailEnabled: flag("emailEnabled"),
    businessHoursEnabled: flag("businessHoursEnabled"),
    logoEnabled: flag("logoEnabled"),
    descriptionEnabled: flag("descriptionEnabled"),
    copyrightEnabled: flag("copyrightEnabled"),
  }
}

function mapSections(value: unknown): FooterSection[] {
  if (!Array.isArray(value)) return []
  return value.flatMap((entry): FooterSection[] => {
    if (!isRecord(entry)) return []
    const kind = entry.kind
    const placement = entry.placement
    if (
      typeof entry.id !== "number"
      || typeof entry.title !== "string"
      || !isFooterKind(kind)
      || (placement !== "main" && placement !== "bottom")
    ) return []
    const items = Array.isArray(entry.items) ? entry.items.flatMap((item): FooterItem[] => {
      if (!isRecord(item) || typeof item.id !== "number" || typeof item.label !== "string") return []
      return [{
        id: item.id,
        label: item.label,
        url: stringValue(item.url),
        imageUrl: stringValue(item.imageUrl),
      }]
    }) : []
    return [{
      id: entry.id,
      title: entry.title,
      kind,
      placement,
      items,
    }]
  })
}

export async function getFooterContent(): Promise<FooterContent> {
  if (!apiBaseUrl) return emptyFooter
  try {
    const response = await fetch(`${apiBaseUrl}/footer`, { cache: "no-store" })
    if (!response.ok) return emptyFooter
    const result: unknown = await response.json()
    if (!isRecord(result)) return emptyFooter
    return {
      settings: mapSettings(result.settings),
      sections: mapSections(result.sections),
    }
  } catch {
    return emptyFooter
  }
}
