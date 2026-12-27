import Image from "next/image"
import Link from "next/link"
import { shouldUnoptimizeImage } from "@/lib/image-utils"
import type { Category } from "@/lib/types"
import {
  Carousel,
  CarouselContent,
  CarouselItem,
  CarouselNext,
  CarouselPrevious,
} from "@/components/ui/carousel"

interface CategoryGridProps {
  categories: Category[]
  title?: string
  subtitle?: string
}

export function CategoryGrid({
  categories,
  title = "Shop by Category",
  subtitle = "Find the perfect outfit for every occasion",
}: CategoryGridProps) {
  return (
    <section className="mx-auto max-w-7xl px-4 py-12 md:py-20">
      <div className="mb-8 text-center md:mb-12">
        <h2 className="text-3xl md:text-4xl font-serif font-black text-[#772237]">
          {title}
        </h2>
       
        <p className="mt-3 font-medium text-gray-600 md:mt-4">{subtitle}</p>
      </div>

      {categories.length > 0 && (
        <Carousel opts={{ align: "start" }} className="px-1">
          <CarouselContent>
            {categories.map((cat) => (
              <CarouselItem key={cat.id} className="basis-[86%] sm:basis-1/2 lg:basis-1/4">
                <Link
                  href={`/category/${cat.slug}`}
                  className="group relative block overflow-hidden rounded-[2rem] shadow-lg transition-all duration-300 hover:-translate-y-1 hover:shadow-2xl"
                >
                  <div className="relative aspect-[4/5] w-full">
                    <Image
                      src={cat.image}
                      alt={cat.name}
                      fill
                      unoptimized={shouldUnoptimizeImage(cat.image)}
                      className="object-cover transition-transform duration-700 group-hover:scale-110"
                      sizes="(max-width: 640px) 86vw, (max-width: 1024px) 50vw, 25vw"
                    />
                    <div className="absolute inset-0 bg-gradient-to-t from-[#772237]/90 via-transparent to-transparent opacity-80 transition-opacity group-hover:opacity-100" />
                  </div>
                  <div className="absolute inset-x-0 bottom-0 p-6 text-center text-white">
                    <h3 className="text-2xl font-medium capitalize drop-shadow-md">{cat.name}</h3>
                    <div className="mt-2 inline-block rounded-full bg-[#ed701d] px-4 py-1 text-xs font-bold uppercase tracking-widest">
                      {cat.count} Items
                    </div>
                  </div>
                </Link>
              </CarouselItem>
            ))}
          </CarouselContent>
          {categories.length > 1 && (
            <>
              <CarouselPrevious aria-label="Previous categories" className="left-2 z-10 h-10 w-10 border-0 bg-white text-[#772237] shadow-md hover:bg-[#772237] hover:text-white disabled:opacity-40" />
              <CarouselNext aria-label="Next categories" className="right-2 z-10 h-10 w-10 border-0 bg-white text-[#772237] shadow-md hover:bg-[#772237] hover:text-white disabled:opacity-40" />
            </>
          )}
        </Carousel>
      )}
    </section>
  )
}