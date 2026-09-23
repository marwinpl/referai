import * as React from "react"

import { cn } from "@/lib/utils"

// This repo has no @radix-ui/react-progress dependency installed, so this
// is a minimal div-based determinate bar (0-100) rather than a Radix
// primitive wrapper — matches every other file in this directory in style
// (data-slot, cn(), forwarded props) but not in implementation substrate.
function Progress({
  className,
  value,
  ...props
}: React.ComponentProps<"div"> & { value: number }) {
  const clamped = Math.min(100, Math.max(0, value))

  return (
    <div
      data-slot="progress"
      role="progressbar"
      aria-valuemin={0}
      aria-valuemax={100}
      aria-valuenow={clamped}
      className={cn(
        "bg-primary/20 relative h-2 w-full overflow-hidden rounded-full",
        className
      )}
      {...props}
    >
      <div
        data-slot="progress-indicator"
        className="bg-primary h-full w-full flex-1 transition-transform duration-300 ease-out"
        style={{ transform: `translateX(-${100 - clamped}%)` }}
      />
    </div>
  )
}

export { Progress }
