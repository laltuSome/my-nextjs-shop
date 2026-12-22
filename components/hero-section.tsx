"use client"

import { useState, useEffect } from "react"
import Image from "next/image"
import Link from "next/link"
import { Button } from "@/components/ui/button"
import { Phone } from "lucide-react"
import { useStoreSettings } from "@/components/store-settings-provider"

const sliderImages = [
  "/images/banner1.jpg",
  "/images/banner2.jpg",
  "/images/banner3.jpg",
]

export function HeroSection({ startingPrice }: { startingPrice: number | null }) {
  const settings = useStoreSettings()
  const whatsappNumber = settings.whatsappNumber.replace(/\D/g, "")
  const [currentSlide, setCurrentSlide] = useState(0)
  const heroImages = settings.hero.imageUrl ? [settings.hero.imageUrl] : sliderImages

  useEffect(() => {
    if (heroImages.length < 2) return
    const timer = setInterval(() => setCurrentSlide((previous) => (previous + 1) % heroImages.length), 4000)
    return () => clearInterval(timer)
  }, [heroImages.length])

  return (

    <section className="relative min-h-[85vh] w-full overflow-hidden flex items-center bg-[#fff8e7]">
      
      {/* Background Layer */}
      <div className="absolute inset-0 z-0 bg-[#fff8e7]" />

      {/* Container: 'max-w-7xl' theke bariye 'max-w-[1440px]' kora hoyeche jate wide lage */}
      <div className="relative z-10 mx-auto flex max-w-[1440px] w-full flex-col items-center gap-12 px-8 py-12 md:flex-row-reverse md:py-20">
        
        {/* Right Side: Text Content */}
        <div className="flex flex-1 flex-col items-center gap-6 text-center md:items-start md:text-left">
          
       
            <Image 
            src={settings.logoUrl || "/brand.webp"}
            alt={settings.websiteName} unoptimized 
            width={400}               
            height={102} 
            className="object-contain mb-4"
          />
          {/* Font Size: lg:text-8xl theke lg:text-7xl kora hoyeche jate khub boro na lage */}
          <h1 className="whitespace-pre-line text-balance font-serif text-5xl font-extrabold leading-tight tracking-tight text-foreground md:text-5xl lg:text-7xl">
            {settings.hero.title || "Beautiful dresses for Laddu Gopal"}
          </h1>
          
          <p className="mb-4 max-w-xl text-pretty text-base font-medium leading-relaxed text-muted-foreground md:text-lg">
            {settings.hero.subtitle || settings.description}
          </p>

          <div className="flex flex-wrap items-center gap-4 mt-2">
            <Button asChild size="lg" className="h-14 gap-2 rounded-2xl px-10 text-base font-bold">
              <Link href={settings.hero.buttonHref || "/products"}>
                {settings.hero.buttonLabel || "Explore Collection"}
              </Link>
            </Button>
            
            {whatsappNumber && <Button asChild size="lg" variant="outline" className="h-14 gap-2 rounded-2xl bg-transparent px-10 text-base">
              <a href={`https://wa.me/${whatsappNumber}`} target="_blank" rel="noopener noreferrer">
                <Phone className="h-5 w-5" />
                WhatsApp Order
              </a>
            </Button>}
          </div>
        </div>

        {/* Left Side: Slider (Wide frame) */}
        <div className="relative flex-1 w-full max-w-xl">
          <div className="relative aspect-[4/4] w-full overflow-hidden ">
            {heroImages.map((img, index) => (
              <div
                key={index}
                className={`absolute inset-0 transition-opacity duration-1000 ${
                  index === currentSlide ? "opacity-100" : "opacity-0"
                }`}
              >
                <Image src={img} alt={`${settings.websiteName} featured collection`} fill className="scale-105 object-cover" priority={index === 0} unoptimized />
              </div>
            ))}
          </div>
          
         {startingPrice !== null && <div className="absolute -bottom-8 -left-8 rounded-[2rem] border bg-card px-10 py-6 text-card-foreground shadow-lg transition-transform duration-300 hover:scale-105">
            <p className="mb-1 text-[11px] font-bold uppercase tracking-[0.25em] text-muted-foreground">Starting from</p>
            <p className="text-4xl font-black">{settings.currencySymbol}{startingPrice.toFixed(2)}</p>
          </div>}
        </div>

      </div>
    </section>
  )
}
