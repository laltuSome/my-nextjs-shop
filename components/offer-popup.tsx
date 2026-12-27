"use client"

import Image from "next/image"
import Link from "next/link"
import { useEffect, useState } from "react"
import { Button } from "@/components/ui/button"
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog"
import { shouldUnoptimizeImage } from "@/lib/image-utils"
import type { OfferPopupSettings } from "@/lib/store-api"

const dismissalKey = "rudranjali-offer-popup-dismissed"

export function OfferPopup({ settings }: { settings: OfferPopupSettings }) {
  const [open, setOpen] = useState(false)
  const revision = JSON.stringify([
    settings.title,
    settings.description,
    settings.imageUrl,
    settings.imageAlt,
    settings.buttonLabel,
    settings.buttonUrl,
  ])
  const sessionKey = `${dismissalKey}:${revision}`

  useEffect(() => {
    if (!settings.enabled || settings.title.trim() === "") return
    if (sessionStorage.getItem(sessionKey) === "1") return
    const timer = window.setTimeout(() => setOpen(true), 4000)
    return () => window.clearTimeout(timer)
  }, [sessionKey, settings.enabled, settings.title])

  if (!settings.enabled || settings.title.trim() === "") return null

  const handleOpenChange = (nextOpen: boolean) => {
    if (!nextOpen) sessionStorage.setItem(sessionKey, "1")
    setOpen(nextOpen)
  }

  const action = settings.buttonLabel && settings.buttonUrl
    ? settings.buttonUrl.startsWith("/")
      ? <Link href={settings.buttonUrl} onClick={() => handleOpenChange(false)}><Button className="h-11 w-full bg-[#ed701d] font-bold text-white hover:bg-[#772237]">{settings.buttonLabel}</Button></Link>
      : <a href={settings.buttonUrl} target="_blank" rel="noopener noreferrer" onClick={() => handleOpenChange(false)}><Button className="h-11 w-full bg-[#ed701d] font-bold text-white hover:bg-[#772237]">{settings.buttonLabel}</Button></a>
    : null

  return (
    <Dialog open={open} onOpenChange={handleOpenChange}>
      <DialogContent className="max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-3xl overflow-y-auto border-0 bg-[#fff8e7] p-0 shadow-2xl">
        <div className={settings.imageUrl ? "grid sm:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]" : ""}>
          {settings.imageUrl && (
            <div className="relative aspect-[16/9] w-full sm:aspect-auto sm:min-h-[320px]">
              <Image
                src={settings.imageUrl}
                alt={settings.imageAlt || settings.title}
                fill
                unoptimized={shouldUnoptimizeImage(settings.imageUrl)}
                sizes="(max-width: 640px) 100vw, 40vw"
                className="object-cover"
              />
            </div>
          )}
          <div className="flex flex-col justify-center gap-5 p-6 pr-14 sm:p-9 sm:pr-16">
            <DialogHeader className="gap-3 text-left">
              <DialogTitle className="font-serif text-2xl font-bold leading-tight text-[#772237] sm:text-3xl">
                {settings.title}
              </DialogTitle>
              <DialogDescription className={settings.description ? "whitespace-pre-line text-base leading-relaxed text-foreground" : "sr-only"}>
                {settings.description || "A special offer from Rudranjali Store."}
              </DialogDescription>
            </DialogHeader>
            {action}
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}
