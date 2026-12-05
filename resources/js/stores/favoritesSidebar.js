// resources/js/stores/sourcesSidebar.js

import { cookieStore } from '../utils/cookie'

export default () => ({
  init() {
    this.showInactive =
      cookieStore.get('favorites_sidebar_show_inactive', '0') === '1'
  },

  showInactive: false,

  toggleInactive() {
    this.showInactive = !this.showInactive
    cookieStore.set(
      'favorites_sidebar_show_inactive',
      this.showInactive ? '1' : '0'
    )
  },

  setInactive(value) {
    this.showInactive = !!value
    cookieStore.set(
      'favorites_sidebar_show_inactive',
      this.showInactive ? '1' : '0'
    )
  }
})
