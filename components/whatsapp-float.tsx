"use client"

import { MessageCircle } from "lucide-react"
import { useStoreSettings } from "@/components/store-settings-provider"

export function WhatsAppFloat() {
  const { whatsappNumber } = useStoreSettings()
  const number = whatsappNumber.replace(/\D/g, "")
  if (number.length < 8 || number.length > 15) return null

  return (
    <a
      href={`https://wa.me/${number}`}
      target="_blank"
      rel="noopener noreferrer"
      className="fixed bottom-6 right-6 z-50 flex size-14 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-lg transition-transform hover:scale-105 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
      aria-label="Contact the store on WhatsApp"
    >
      <MessageCircle className="size-6" aria-hidden="true" />
    </a>
  )
}
