"use client"

import { MessageSquare } from "lucide-react"
import { Button } from "@/components/ui/button"
import { useStoreSettings } from "@/components/store-settings-provider"

export function WhatsAppCTA() {
  const settings = useStoreSettings()
  const number = settings.whatsappNumber.replace(/\D/g, "")
  const whatsappUrl = number.length >= 8 && number.length <= 15 ? `https://wa.me/${number}?text=${encodeURIComponent(`Hello, I have a question about ${settings.websiteName}.`)}` : null
  const paymentMethods = [settings.codEnabled && "Cash on delivery", settings.upiEnabled && "UPI payment"].filter(Boolean)

  return (
    <section className="bg-primary py-16 text-primary-foreground">
      <div className="mx-auto flex max-w-7xl flex-col items-center gap-5 px-4 text-center">
        <h2 className="text-balance font-serif text-3xl font-bold md:text-4xl">{whatsappUrl ? "Questions about an order?" : "How can we help?"}</h2>
        <p className="max-w-xl text-pretty text-base leading-relaxed opacity-90">{settings.supportMessage || "Get in touch with the store for product and order support."}</p>
        {whatsappUrl && <a href={whatsappUrl} target="_blank" rel="noopener noreferrer" className="mt-2">
          <Button className="gap-3 rounded-full bg-secondary px-8 py-6 text-secondary-foreground hover:bg-secondary/90">
            <MessageSquare className="size-5" aria-hidden="true" />Message on WhatsApp
          </Button>
        </a>}
        {paymentMethods.length > 0 && <p className="text-sm opacity-90">Available payment methods: {paymentMethods.join(" · ")}</p>}
      </div>
    </section>
  )
}
