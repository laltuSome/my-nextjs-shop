import {
  Carousel,
  CarouselContent,
  CarouselItem,
  CarouselNext,
  CarouselPrevious,
} from "@/components/ui/carousel"
import type { HomepageStoreSlide } from "@/lib/store-api"

interface OurStoreSectionProps {
  title: string
  description: string
  slides: HomepageStoreSlide[]
}

export function OurStoreSection({ title, description, slides }: OurStoreSectionProps) {
  if (slides.length === 0) return null

  return (
    <section className="bg-[#fff8e7] py-12 md:py-20">
      <div className="mx-auto max-w-7xl px-4">
        <div className="mb-8 flex flex-col gap-3 text-center md:mb-12">
          <p className="text-xs font-bold uppercase tracking-[0.24em] text-[#ed701d]">Our Store</p>
          <h2 className="font-serif text-3xl font-black text-[#772237] md:text-5xl">{title}</h2>
          <p className="mx-auto max-w-3xl text-sm leading-7 text-gray-600 md:text-base">{description}</p>
        </div>

        <Carousel opts={{ align: "center" }} className="relative px-1">
          <CarouselContent>
            {slides.map((slide, index) => (
              <CarouselItem key={`${slide.src}-${index}`} className="basis-full sm:basis-1/2 lg:basis-1/3">
                <figure className="overflow-hidden rounded-3xl border border-[#eee6d3] bg-white shadow-lg">
                  <div className="aspect-[4/3] w-full bg-[#f7f1e7]">
                    {slide.type === "video" ? (
                      <video
                        src={slide.src}
                        aria-label={slide.alt || slide.caption || title}
                        controls
                        playsInline
                        preload="metadata"
                        className="h-full w-full object-contain"
                      />
                    ) : (
                      <img
                        src={slide.src}
                        alt={slide.alt || slide.caption || title}
                        loading="lazy"
                        className="h-full w-full object-contain"
                      />
                    )}
                  </div>
                  {slide.caption && (
                    <figcaption className="px-5 py-4 text-center text-sm font-semibold text-[#772237] md:px-8 md:py-5 md:text-base">
                      {slide.caption}
                    </figcaption>
                  )}
                </figure>
              </CarouselItem>
            ))}
          </CarouselContent>
          {slides.length > 1 && (
            <>
              <CarouselPrevious
                aria-label="Previous store photos"
                className="left-2 z-10 h-10 w-10 border-0 bg-white text-[#772237] shadow-md hover:bg-[#772237] hover:text-white disabled:opacity-40 sm:left-4"
              />
              <CarouselNext
                aria-label="Next store photos"
                className="right-2 z-10 h-10 w-10 border-0 bg-white text-[#772237] shadow-md hover:bg-[#772237] hover:text-white disabled:opacity-40 sm:right-4"
              />
            </>
          )}
        </Carousel>
      </div>
    </section>
  )
}
