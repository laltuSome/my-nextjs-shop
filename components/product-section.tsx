import Image from "next/image"
import Link from "next/link"
import { ArrowRight } from "lucide-react"
import { Button } from "@/components/ui/button"
import { shouldUnoptimizeImage } from "@/lib/image-utils"
import {
  Carousel,
  CarouselContent,
  CarouselItem,
  CarouselNext,
  CarouselPrevious,
} from "@/components/ui/carousel"
import type { Product } from "@/lib/types"

interface ProductSectionProps {
  title: string
  subtitle?: string
  products: Product[]
  viewAllHref?: string
}

export function ProductSection({ title, subtitle, products, viewAllHref }: ProductSectionProps) {
  if (products.length === 0) return null
  const arrowVisibility = products.length <= 2 ? "sm:hidden" : products.length === 3 ? "lg:hidden" : ""

  const getWhatsAppLink = (product: Product) => {
    const message = encodeURIComponent(
      `Namaskar! I am interested in this product:\n\n*Product:* ${product.title}\n*Price:* ₹${product.salePrice || product.price}\n\nPlease provide more details.`
    );
    return `https://wa.me/918637824619?text=${message}`;
  };

  return (
    <section className="mx-auto max-w-7xl px-4 py-10 md:py-16">
      <Carousel opts={{ align: "start" }} className="px-1">
        <div className="mb-6 flex items-end justify-between gap-3 border-b pb-5 md:mb-8">
          <div className="min-w-0">
            <h2 className="font-serif text-3xl font-bold text-[#772237] md:text-5xl">{title}</h2>
            {subtitle && <p className="mt-2 text-sm italic text-muted-foreground md:text-lg">{subtitle}</p>}
          </div>
          <div className="flex shrink-0 items-center gap-2">
            {viewAllHref && (
              <Link href={viewAllHref} className="hidden sm:block">
                <Button variant="ghost" className="gap-2 font-bold text-[#772237] hover:bg-[#772237]/10">
                  View All <ArrowRight className="h-5 w-5" />
                </Button>
              </Link>
            )}
            {products.length > 1 && (
              <>
                <CarouselPrevious aria-label={`Previous ${title}`} className={`static h-9 w-9 translate-y-0 border-gray-200 bg-white text-[#772237] shadow-sm disabled:opacity-40 ${arrowVisibility}`} />
                <CarouselNext aria-label={`Next ${title}`} className={`static h-9 w-9 translate-y-0 border-gray-200 bg-white text-[#772237] shadow-sm disabled:opacity-40 ${arrowVisibility}`} />
              </>
            )}
          </div>
        </div>

        <CarouselContent>
          {products.map((product) => (
            <CarouselItem key={product.id} className="basis-[88%] sm:basis-1/2 lg:basis-1/3">
              <div className="group flex h-full flex-col rounded-3xl border border-gray-100 bg-white p-4 transition-all duration-300 hover:shadow-xl">
                <Link href={`/product/${product.slug}`} className="relative mb-4 block aspect-square overflow-hidden rounded-2xl bg-gray-50">
                  <Image
                    src={product.image || "/brand.webp"}
                    alt={product.title}
                    fill
                    sizes="(max-width: 640px) 88vw, (max-width: 1024px) 50vw, 33vw"
                    unoptimized={shouldUnoptimizeImage(product.image)}
                    className="object-cover transition-transform duration-500 group-hover:scale-105"
                  />
                </Link>
                <div className="mb-5 flex-grow space-y-2">
                  <Link href={`/product/${product.slug}`}>
                    <h3 className="line-clamp-1 text-xl font-bold text-gray-800 transition-colors hover:text-[#772237] md:text-2xl">
                      {product.title}
                    </h3>
                  </Link>
                  <div className="flex items-baseline gap-2">
                    <span className="text-2xl font-black text-[#772237] md:text-3xl">
                      ₹{product.salePrice || product.price}
                    </span>
                    {product.salePrice && (
                      <span className="text-sm text-gray-400 line-through">₹{product.price}</span>
                    )}
                  </div>
                </div>
                <div className="mt-auto grid grid-cols-2 gap-2">
                  <Link href={`/product/${product.slug}`} className="w-full">
                    <Button className="h-11 w-full rounded-xl bg-[#772237] text-sm font-bold text-white hover:bg-[#5f1c2d]">
                      Details
                    </Button>
                  </Link>
                  <a href={getWhatsAppLink(product)} target="_blank" rel="noopener noreferrer" className="w-full">
                    <Button className="h-11 w-full rounded-xl bg-[#ed701d] text-sm font-bold text-white hover:bg-[#d65f12]">
                      Order
                    </Button>
                  </a>
                </div>
              </div>
            </CarouselItem>
          ))}
        </CarouselContent>

        {viewAllHref && (
          <div className="mt-8 sm:hidden">
            <Link href={viewAllHref}>
              <Button className="w-full rounded-xl bg-[#772237] py-6 font-bold text-white">
                View All Products <ArrowRight className="ml-2 h-5 w-5" />
              </Button>
            </Link>
          </div>
        )}
      </Carousel>
    </section>
  )
}