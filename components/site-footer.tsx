"use client"

import Link from "next/link"
import { MessageCircle, Phone, Mail, MapPin } from "lucide-react"
import { useStoreSettings } from "@/components/store-settings-provider"

export function SiteFooter() {
  const settings = useStoreSettings()
  const whatsapp = settings.whatsappNumber.replace(/\D/g, "")
  const whatsappUrl = whatsapp.length >= 8 && whatsapp.length <= 15 ? `https://wa.me/${whatsapp}` : null

  return (
    <footer className="border-t border-border bg-muted text-foreground">
      <div className="mx-auto max-w-7xl px-4 py-16">
        <div className="grid gap-12 sm:grid-cols-2 lg:grid-cols-4">
          <div className="flex flex-col gap-5">
            <Link href="/" className="flex items-center gap-3">
              {settings.logoUrl ? <img src={settings.logoUrl} alt={settings.brandName} className="h-12 max-w-40 object-contain" /> : <span className="flex size-12 items-center justify-center rounded-2xl bg-primary font-serif text-2xl font-bold text-primary-foreground">{settings.brandName.slice(0, 1)}</span>}
              <span className="text-xl font-bold text-primary">{settings.brandName}</span>
            </Link>
            <p className="text-sm leading-relaxed text-muted-foreground">{settings.footer.tagline || settings.description}</p>
            {settings.businessAddress && <p className="flex items-start gap-2 text-sm text-muted-foreground"><MapPin className="mt-0.5 size-4 shrink-0" />{settings.businessAddress}</p>}
          </div>

          <div>
            <h3 className="mb-6 text-xs font-bold uppercase tracking-[0.16em] text-primary">Quick Links</h3>
            <nav className="flex flex-col gap-3" aria-label="Footer navigation">
              {[...settings.navigation, ...settings.footer.customLinks].map((item) => <Link key={item.href} href={item.href} className="w-fit text-sm text-muted-foreground transition-colors hover:text-primary">{item.label}</Link>)}
            </nav>
          </div>

          {settings.footer.legalLinks.length > 0 && <div>
            <h3 className="mb-6 text-xs font-bold uppercase tracking-[0.16em] text-primary">Information</h3>
            <nav className="flex flex-col gap-3" aria-label="Store policies">
              {settings.footer.legalLinks.map((item) => <Link key={item.href} href={item.href} className="w-fit text-sm text-muted-foreground hover:text-primary">{item.label}</Link>)}
            </nav>
          </div>}

          <div>
            <h3 className="mb-6 text-xs font-bold uppercase tracking-[0.16em] text-primary">Support</h3>
            <div className="flex flex-col gap-4">
              {whatsappUrl && <a href={whatsappUrl} target="_blank" rel="noopener noreferrer" className="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-5 py-3 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"><MessageCircle className="size-5" />WhatsApp</a>}
              {settings.phoneNumber && <a href={`tel:${settings.phoneNumber}`} className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-primary"><Phone className="size-4" />{settings.phoneNumber}</a>}
              {settings.email && <a href={`mailto:${settings.email}`} className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-primary"><Mail className="size-4" />{settings.email}</a>}
              {settings.businessHours && <div className="flex flex-col gap-1"><p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Business hours</p><p className="text-sm text-muted-foreground">{settings.businessHours}</p></div>}
            </div>
          </div>
        </div>

        <div className="mt-16 flex flex-col items-center justify-between gap-4 border-t border-border pt-8 text-xs text-muted-foreground md:flex-row">
          <p>{settings.footer.copyrightText || `© ${new Date().getFullYear()} ${settings.websiteName}`}</p>
          <div className="flex flex-wrap justify-center gap-4">
            {Object.entries(settings.socialLinks).map(([name, url]) => <a key={name} href={url} target="_blank" rel="noopener noreferrer" className="capitalize hover:text-primary">{name}</a>)}
          </div>
        </div>
      </div>
    </footer>
  )
}
