import Link from "next/link"
import { MessageCircle, Phone } from "lucide-react"
import { getFooterContent, type FooterItem, type FooterSection, type FooterSettings } from "@/lib/footer-api"

function safeHref(value: string): string | null {
  if (value.startsWith("/") && !value.startsWith("//") && !value.includes("\\") && !/[\u0000-\u0020]/.test(value)) return value
  if (/^mailto:[^\s]+$/i.test(value) || /^tel:\+?[0-9(). -]{3,30}$/i.test(value)) return value
  if (/^https:\/\/[^\s]+$/i.test(value)) return value
  return null
}

function safeImageSrc(value: string): string | null {
  if (value.startsWith("/") && !value.startsWith("//") && !value.includes("\\") && !/[\u0000-\u0020]/.test(value)) return value
  if (/^https:\/\/[^\s]+$/i.test(value)) return value
  return null
}

function safeMapsEmbedSrc(value: string): string | null {
  if (!/^https:\/\/[^\s]+$/i.test(value)) return null
  try {
    const url = new URL(value)
    const host = url.hostname.toLowerCase()
    const googleHost = host === "google.com" || host.endsWith(".google.com")
    const standardEmbed = host === "maps.google.com" && url.pathname === "/maps" && url.searchParams.get("output") === "embed"
    const iframeEmbed = googleHost && url.pathname.startsWith("/maps/embed")
    return standardEmbed || iframeEmbed ? url.toString() : null
  } catch {
    return null
  }
}

function FooterLink({ item, className }: { item: FooterItem; className: string }) {
  const href = safeHref(item.url)
  if (!href) return <span className={className}>{item.label}</span>
  if (href.startsWith("/")) {
    return <Link href={href} className={className}>{item.label}</Link>
  }
  return <a href={href} target={href.startsWith("https://") ? "_blank" : undefined} rel={href.startsWith("https://") ? "noopener noreferrer" : undefined} className={className}>{item.label}</a>
}

function FooterItems({ section }: { section: FooterSection }) {
  if (section.kind === "payment") {
    return (
      <div className="flex flex-wrap items-center gap-3">
        {section.items.map((item) => {
          const image = safeImageSrc(item.imageUrl)
          return image
            ? <img key={item.id} src={image} alt={item.label} className="h-7 w-auto max-w-16 object-contain" />
            : <span key={item.id} className="text-xs font-semibold text-gray-500">{item.label}</span>
        })}
      </div>
    )
  }

  return (
    <nav className="flex flex-col gap-3" aria-label={section.title}>
      {section.items.map((item) => (
        section.kind === "information" && !item.url
          ? <p key={item.id} className="text-sm font-semibold text-gray-500">{item.label}</p>
          : <FooterLink key={item.id} item={item} className="w-fit text-sm font-semibold text-gray-500 transition-colors hover:text-[#ed701d]" />
      ))}
    </nav>
  )
}

function Brand({ settings }: { settings: FooterSettings }) {
  const name = settings.storeNameEnabled ? settings.storeName : ""
  const tagline = settings.brandTaglineEnabled ? settings.brandTagline : ""
  const logo = settings.logoEnabled ? safeImageSrc(settings.logoUrl) : null
  const description = settings.descriptionEnabled ? settings.description : ""
  if (!name && !tagline && !logo && !description) return null

  return (
    <div className="flex flex-col gap-5">
      {(name || tagline || logo) && (
        <Link href="/" className="group flex items-center gap-3">
          {logo
            ? <img src={logo} alt={name || tagline} className="h-12 w-12 rounded-2xl object-contain" />
            : <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#772237] font-serif text-2xl font-black text-white shadow-lg transition-transform group-hover:rotate-12">
                {(name || tagline).charAt(0).toUpperCase()}
              </div>}
          <div className="flex flex-col">
            {name && <span className="text-xl font-black uppercase leading-none tracking-tighter text-[#772237]">{name}</span>}
            {tagline && <span className="text-[10px] font-bold uppercase tracking-[0.2em] text-[#ed701d]">{tagline}</span>}
          </div>
        </Link>
      )}
      {description && <p className="text-sm font-medium leading-relaxed text-gray-600">{description}</p>}
    </div>
  )
}

function SupportDetails({ settings }: { settings: FooterSettings }) {
  const whatsappNumber = settings.whatsapp.replace(/\D/g, "")
  const phoneNumber = settings.phone.replace(/[^\d+]/g, "")
  const showWhatsApp = settings.whatsappEnabled && whatsappNumber.length > 0 && settings.whatsappLabel !== ""
  const showHours = settings.businessHoursEnabled && settings.businessHours !== "" && settings.businessHoursLabel !== ""
  const showPhone = settings.phoneEnabled && phoneNumber !== ""
  const showEmail = settings.emailEnabled && settings.email !== ""
  const showAddress = settings.addressEnabled && settings.storeAddress !== ""
  const showMap = settings.mapsEnabled && settings.mapsUrl !== ""
  const mapHref = safeHref(settings.mapsUrl)
  const mapEmbedSrc = safeMapsEmbedSrc(settings.mapsUrl)

  return (
    <div className="flex flex-col gap-4">
      {showWhatsApp && (
        <a
          href={`https://wa.me/${whatsappNumber}`}
          target="_blank"
          rel="noopener noreferrer"
          className="inline-flex items-center justify-center gap-2 rounded-xl bg-[#25D366] px-5 py-3 text-sm font-bold text-white shadow-md transition-all hover:scale-105 hover:bg-[#1da851] active:scale-95"
        >
          <MessageCircle className="h-5 w-5" />
          {settings.whatsappLabel}
        </a>
      )}
      {showHours && (
        <div className="space-y-1">
          <p className="text-[11px] font-bold uppercase tracking-tight text-gray-400">{settings.businessHoursLabel}</p>
          <p className="whitespace-pre-line text-xs font-semibold text-gray-600">{settings.businessHours}</p>
        </div>
      )}
      {showPhone && (
        <a href={`tel:${phoneNumber}`} className="inline-flex w-fit items-center gap-2 text-sm font-semibold text-gray-500 hover:text-[#ed701d]">
          <Phone className="h-4 w-4" />{settings.phone}
        </a>
      )}
      {showEmail && <a href={`mailto:${settings.email}`} className="w-fit text-sm font-semibold text-gray-500 hover:text-[#ed701d]">{settings.email}</a>}
      {showAddress && (
        <p className="text-sm font-semibold text-gray-500">
          {showMap && mapHref
            ? <a href={mapHref} target="_blank" rel="noopener noreferrer" className="hover:text-[#ed701d]">{settings.storeAddress}</a>
            : settings.storeAddress}
        </p>
      )}
      {showMap && mapHref && settings.mapsLabel !== "" && <a href={mapHref} target="_blank" rel="noopener noreferrer" className="w-fit text-sm font-semibold text-gray-500 hover:text-[#ed701d]">{settings.mapsLabel}</a>}
      {showMap && mapEmbedSrc && (
        <iframe
          src={mapEmbedSrc}
          title={settings.mapsLabel || settings.storeAddress}
          loading="lazy"
          referrerPolicy="no-referrer-when-downgrade"
          allowFullScreen
          className="h-40 w-full rounded-xl border-0"
        />
      )}
    </div>
  )
}

function Section({ section, settings }: { section: FooterSection; settings: FooterSettings | null }) {
  return (
    <div>
      <h3 className="mb-6 text-xs font-black uppercase tracking-[0.2em] text-[#772237]">{section.title}</h3>
      {section.kind === "support"
        ? <>{settings && <SupportDetails settings={settings} />}<div className="mt-4"><FooterItems section={section} /></div></>
        : <FooterItems section={section} />}
    </div>
  )
}

function Copyright({ settings }: { settings: FooterSettings }) {
  if (!settings.copyrightEnabled || !settings.copyrightText) return null
  const storeName = settings.storeNameEnabled ? settings.storeName : ""
  return <p>{settings.copyrightText.replaceAll("{year}", String(new Date().getFullYear())).replaceAll("{store}", storeName)}</p>
}

export async function SiteFooter() {
  const content = await getFooterContent()
  const settings = content.settings
  const mainSections = content.sections.filter((section) => section.placement === "main")
  const bottomSections = content.sections.filter((section) => section.placement === "bottom")

  return (
    <footer className="border-t border-gray-200 bg-[#f1f1f1] text-gray-800">
      <div className="mx-auto max-w-7xl px-4 py-16">
        <div className="grid gap-12 sm:grid-cols-2 lg:grid-cols-4">
          {settings && <Brand settings={settings} />}
          {mainSections.map((section) => (
            <Section key={section.id} section={section} settings={settings} />
          ))}
        </div>

        {(settings?.copyrightEnabled && settings.copyrightText || bottomSections.length > 0) && (
          <div className="mt-16 flex flex-col items-center justify-between gap-4 border-t border-gray-300 pt-8 text-[11px] font-bold uppercase tracking-widest text-gray-400 md:flex-row">
            {settings && <Copyright settings={settings} />}
            {bottomSections.map((section) => (
              <div key={section.id} className="flex gap-6" aria-label={section.title}>
                {section.items.map((item) => (
                  <FooterLink key={item.id} item={item} className="hover:text-[#772237]" />
                ))}
              </div>
            ))}
          </div>
        )}
      </div>
    </footer>
  )
}
