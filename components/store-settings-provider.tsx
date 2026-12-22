"use client"

import { createContext, useContext } from "react"
import type { StoreSettings } from "@/lib/store-settings"

const StoreSettingsContext = createContext<StoreSettings | null>(null)

export function StoreSettingsProvider({ children, settings }: { children: React.ReactNode; settings: StoreSettings }) {
  return <StoreSettingsContext.Provider value={settings}>{children}</StoreSettingsContext.Provider>
}

export function useStoreSettings(): StoreSettings {
  const value = useContext(StoreSettingsContext)
  if (!value) throw new Error("useStoreSettings must be used inside StoreSettingsProvider")
  return value
}
