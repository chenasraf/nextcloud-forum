import { ref, computed } from 'vue'
import { ocs } from '@/axios'
import { useUserPreferences } from '@/composables/useUserPreferences'
import type { ForYouSummary } from '@/types'

const EMPTY: ForYouSummary = { mentions: 0, replies: 0, threads: 0, total: 0, newestAt: null }

// Module-scoped so the navigation badge, the banner and the page share one summary
const summary = ref<ForYouSummary>({ ...EMPTY })
let inFlight: Promise<void> | null = null

/**
 * Unread counts for the "For you" page, shown on the navigation badge and the home page banner
 */
export function useForYou() {
  const { preferences, loaded: preferencesLoaded, savePreferences } = useUserPreferences()

  const fetchSummary = async (): Promise<void> => {
    if (inFlight) {
      return inFlight
    }
    inFlight = (async () => {
      try {
        const response = await ocs.get<ForYouSummary>('/for-you/summary')
        summary.value = { ...EMPTY, ...response.data }
      } catch (e) {
        console.error('Failed to fetch "For you" summary:', e)
      } finally {
        inFlight = null
      }
    })()
    return inFlight
  }

  const markAllRead = async (): Promise<void> => {
    await ocs.post('/for-you/read')
    await fetchSummary()
  }

  /** The banner stays hidden until something newer than what it showed arrives */
  const showBanner = computed(
    () =>
      preferencesLoaded.value &&
      summary.value.total > 0 &&
      (summary.value.newestAt ?? 0) > preferences.value.for_you_banner_dismissed_at,
  )

  const dismissBanner = async (): Promise<void> => {
    const newestAt = summary.value.newestAt
    if (newestAt === null) {
      return
    }
    preferences.value = { ...preferences.value, for_you_banner_dismissed_at: newestAt }
    try {
      await savePreferences({ for_you_banner_dismissed_at: newestAt })
    } catch (e) {
      console.error('Failed to hide the "For you" banner:', e)
    }
  }

  return {
    summary,
    fetchSummary,
    markAllRead,
    showBanner,
    dismissBanner,
  }
}
