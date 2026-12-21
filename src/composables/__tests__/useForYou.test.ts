import { describe, it, expect, vi, beforeEach } from 'vitest'
import { ref } from 'vue'

// Uses global mock for @/axios from test-setup.ts

const mockPreferences = ref({ for_you_banner_dismissed_at: 0 })
const mockLoaded = ref(true)
const mockSavePreferences = vi.fn()

vi.mock('@/composables/useUserPreferences', () => ({
  useUserPreferences: () => ({
    preferences: mockPreferences,
    loaded: mockLoaded,
    savePreferences: mockSavePreferences,
  }),
}))

import { useForYou } from '../useForYou'
import { ocs } from '@/axios'

const mockOcsGet = vi.mocked(ocs.get)

describe('useForYou', () => {
  beforeEach(async () => {
    vi.clearAllMocks()
    mockPreferences.value = { for_you_banner_dismissed_at: 0 }
    mockLoaded.value = true
    mockOcsGet.mockResolvedValue({
      data: { mentions: 1, replies: 0, threads: 2, total: 3, newestAt: 500 },
    })
    await useForYou().fetchSummary()
  })

  it('fetches the summary', () => {
    expect(mockOcsGet).toHaveBeenCalledWith('/for-you/summary')
    expect(useForYou().summary.value.total).toBe(3)
  })

  it('shows the banner while there are items newer than the last one it was hidden for', () => {
    mockPreferences.value = { for_you_banner_dismissed_at: 499 }
    expect(useForYou().showBanner.value).toBe(true)

    mockPreferences.value = { for_you_banner_dismissed_at: 500 }
    expect(useForYou().showBanner.value).toBe(false)
  })

  it('keeps the banner hidden until preferences have loaded', () => {
    mockLoaded.value = false
    expect(useForYou().showBanner.value).toBe(false)
  })

  it('remembers the newest item when the banner is hidden', async () => {
    const { dismissBanner, showBanner } = useForYou()

    await dismissBanner()

    expect(mockSavePreferences).toHaveBeenCalledWith({ for_you_banner_dismissed_at: 500 })
    expect(showBanner.value).toBe(false)
  })
})
