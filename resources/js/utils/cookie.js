export const cookieStore = {
  get(key, defaultValue = null) {
    const match = document.cookie.match(
      new RegExp('(^| )' + key + '=([^;]+)')
    )

    return match
      ? decodeURIComponent(match[2])
      : defaultValue
  },

  set(key, value, days = 365) {
    const expires = new Date(
      Date.now() + days * 864e5
    ).toUTCString()

    document.cookie =
      key + '=' + encodeURIComponent(value) +
      '; expires=' + expires +
      '; path=/; SameSite=Lax'
  }
}
