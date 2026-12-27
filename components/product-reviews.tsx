import type { Product } from "@/lib/types"
import { RatingStars } from "@/components/product-rating"

function formattedDate(value: string): string {
  const [year, month, day] = value.split("-")
  return year && month && day ? `${day}/${month}/${year}` : value
}

export function ProductReviews({ product }: { product: Product }) {
  const reviews = product.reviews ?? []
  const reviewCount = product.reviewCount ?? 0
  const breakdown = product.ratingBreakdown ?? [5, 4, 3, 2, 1].map((stars) => ({ stars, count: 0 }))

  return (
    <section id="customer-reviews" className="mt-12 border-t border-gray-200 py-8">
      <h2 className="mb-6 font-serif text-2xl font-bold text-[#772237]">Customer reviews</h2>
      <div className="grid gap-8 md:grid-cols-[16rem_minmax(0,1fr)]">
        <aside className="space-y-4">
          <div>
            <p className="text-3xl font-bold text-gray-800">
              {product.rating != null ? product.rating.toFixed(1) : "0.0"} <span className="text-base font-medium text-gray-500">out of 5</span>
            </p>
            <RatingStars rating={product.rating ?? null} size={19} />
            <p className="mt-1 text-sm text-gray-500">{reviewCount} {reviewCount === 1 ? "review" : "reviews"}</p>
          </div>
          <div aria-label="Rating distribution" className="space-y-2">
            {breakdown.map(({ stars, count }) => {
              const percentage = reviewCount > 0 ? Math.round((count / reviewCount) * 100) : 0
              return (
                <div key={stars} className="grid grid-cols-[2.5rem_minmax(0,1fr)_2.5rem] items-center gap-2 text-xs">
                  <span className="text-gray-600">{stars} star</span>
                  <span className="h-3 overflow-hidden rounded-sm bg-gray-200">
                    <span className="block h-full bg-[#ed701d]" style={{ width: `${percentage}%` }} />
                  </span>
                  <span className="text-right text-gray-500">{percentage}%</span>
                </div>
              )
            })}
          </div>
        </aside>

        <div>
          {reviews.length === 0 ? (
            <p className="rounded-xl border border-gray-200 bg-white p-5 text-sm text-gray-500">
              No customer reviews have been added yet.
            </p>
          ) : (
            <div className="divide-y divide-gray-200">
              {reviews.map((review) => (
                <article key={review.id} className="py-5 first:pt-0">
                  <div className="mb-3 flex items-center gap-3">
                    <span className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-[#f7ebed] font-bold text-[#772237]" aria-hidden="true">
                      {review.reviewerName.charAt(0).toUpperCase()}
                    </span>
                    <span className="text-sm font-semibold text-gray-700">{review.reviewerName}</span>
                  </div>
                  <div className="mb-1 flex flex-wrap items-center gap-2">
                    <RatingStars rating={review.rating} />
                    <span className="sr-only">{review.rating} out of 5 stars</span>
                    <h3 className="font-bold text-gray-800">{review.title}</h3>
                  </div>
                  <p className="mb-2 text-xs text-gray-500">Reviewed on {formattedDate(review.reviewDate)}</p>
                  <p className="whitespace-pre-line text-sm leading-6 text-gray-700">{review.body}</p>
                </article>
              ))}
            </div>
          )}
        </div>
      </div>
    </section>
  )
}
