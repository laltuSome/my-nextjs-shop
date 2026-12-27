import { Star } from "lucide-react"

export function RatingStars({ rating, size = 16 }: { rating: number | null; size?: number }) {
  const safeRating = typeof rating === "number" && Number.isFinite(rating)
    ? Math.max(0, Math.min(5, rating))
    : 0

  return (
    <span className="inline-flex items-center gap-0.5" aria-hidden="true">
      {Array.from({ length: 5 }, (_, index) => {
        const fill = Math.max(0, Math.min(1, safeRating - index)) * 100
        return (
          <span key={index} className="relative inline-block shrink-0" style={{ width: size, height: size }}>
            <Star size={size} className="absolute inset-0 text-gray-300" />
            <span className="absolute inset-y-0 left-0 overflow-hidden" style={{ width: `${fill}%` }}>
              <Star size={size} className="max-w-none fill-[#ed701d] text-[#ed701d]" />
            </span>
          </span>
        )
      })}
    </span>
  )
}

export function ProductRating({
  rating,
  reviewCount = 0,
  compact = false,
}: {
  rating?: number | null
  reviewCount?: number
  compact?: boolean
}) {
  const displayRating = reviewCount > 0 && typeof rating === "number" && Number.isFinite(rating)
    ? rating
    : null
  const label = displayRating != null
    ? `${displayRating.toFixed(1)} out of 5 stars from ${reviewCount} reviews`
    : "No reviews yet"

  return (
    <div role="img" className={`flex items-center gap-1.5 ${compact ? "text-xs" : "text-sm"}`} aria-label={label}>
      <RatingStars rating={displayRating} size={compact ? 14 : 16} />
      {displayRating != null ? (
        <>
          <span className="font-semibold text-gray-700">{displayRating.toFixed(1)}</span>
          <span className="text-gray-500">({reviewCount})</span>
        </>
      ) : (
        <span className="text-gray-500">No reviews</span>
      )}
    </div>
  )
}
