"use client";

import React from 'react';
import Image from 'next/image';
import Link from 'next/link';
import { Sparkles, MessageCircle } from 'lucide-react';
import { Product } from '@/lib/types';
import { useStoreSettings } from '@/components/store-settings-provider'; 

interface ComboSectionProps {
  products: Product[];
}

export const ComboSection = ({ products }: ComboSectionProps) => {
  const settings = useStoreSettings();
  const whatsappNumber = settings.whatsappNumber.replace(/\D/g, "");
  if (!products || products.length === 0) return null;
  const whatsappUrl = (product: Product) => whatsappNumber
    ? `https://wa.me/${whatsappNumber}?text=${encodeURIComponent(`Hello, I am interested in ${product.title}.`)}`
    : `/checkout?productId=${encodeURIComponent(String(product.id))}`;

  return (
    <section className="py-16 bg-gradient-to-b from-[#fffbf5] to-[#fff5e6]">
      <div className="max-w-7xl mx-auto px-6">
        
        {/* Header Section */}
        <div className="text-center mb-12">
          <div className="flex justify-center items-center gap-2 mb-2">
            <Sparkles className="text-orange-500 w-5 h-5 animate-pulse" />
            <h2 className="text-3xl md:text-4xl font-serif font-black text-[#772237]">
              Gopal Ji Special Combos
            </h2>
            <Sparkles className="text-orange-500 w-5 h-5 animate-pulse" />
          </div>
          <p className="text-gray-600 font-medium ">Full Shringar Set: Dress, Jewelry, Pagri & More</p>
       
        </div>

        {/* Combo Grid (3 columns for 3 items) */}
        <div className="grid grid-cols-1 md:grid-cols-3 gap-8">
          {products.map((product) => (
            <div key={product.id} className="group relative bg-white rounded-[2rem] p-4 shadow-sm hover:shadow-2xl transition-all duration-500 border border-orange-100/50 flex flex-col">
              
              {/* Image Container */}
              <div className="relative flex aspect-square items-center justify-center overflow-hidden rounded-[1.5rem] bg-muted">
                {product.image ? <Image
                  src={product.image}
                  alt={product.title}
                  fill
                  sizes="(max-width: 768px) 100vw, 33vw"
                  unoptimized
                  className="object-cover transition-transform duration-700 group-hover:scale-110"
                /> : <span className="text-sm text-muted-foreground">Image unavailable</span>}
                <div className="absolute top-3 left-3 bg-white/90 backdrop-blur-sm px-3 py-1 rounded-full shadow-sm">
                  <span className="text-[10px] font-bold text-orange-600 uppercase tracking-wider">Bundle Deal</span>
                </div>
              </div>

              {/* Product Info */}
              <div className="pt-5 flex-grow">
                <h3 className="text-xl font-bold text-gray-800 mb-2 group-hover:text-[#4d1a27] transition-colors">
                  {product.title}
                </h3>
                
                <p className="mb-4 line-clamp-2 text-sm leading-relaxed text-muted-foreground">
                  {product.description.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim()}
                </p>
                
                <div className="mb-6">
                  {product.salePrice && (
                    <span className="block text-xs text-muted-foreground line-through">M.R.P: {settings.currencySymbol}{Number(product.price).toFixed(2)}</span>
                  )}
                  <span className="text-2xl font-black text-primary">{settings.currencySymbol}{Number(product.salePrice ?? product.price).toFixed(2)}</span>
                </div>
              </div>

              {/* Full Width Order Now Button */}
              <a
                href={whatsappUrl(product)}
                target={whatsappNumber ? "_blank" : undefined}
                rel={whatsappNumber ? "noopener noreferrer" : undefined}
                className="flex w-full items-center justify-center gap-2 rounded-xl bg-primary py-4 font-bold text-primary-foreground transition-colors hover:bg-primary/90"
              >
                <MessageCircle className="w-5 h-5" />
                Order Now
              </a>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
};
