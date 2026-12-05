// pageHeader.js (HEIGHT ONLY)
export default function (Alpine) {
  Alpine.data("pageHeader", () => ({
    height: 80,
    _observer: null,

    init() {
      const updateHeight = () => {
        const h = this.$el?.offsetHeight || 80;
        this.height = h;

        document.documentElement.style.setProperty(
          "--header-height",
          h + "px"
        );
      };

      updateHeight();

      this._observer = new ResizeObserver(updateHeight);
      this._observer.observe(this.$el);
    },

    destroy() {
      if (this._observer) {
        this._observer.disconnect();
      }
    },
  }));
}
