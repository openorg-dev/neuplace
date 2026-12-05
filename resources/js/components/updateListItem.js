export default function (Alpine) {
    Alpine.data(
        "updateListItem",
        (id, initiallyRead, forceRead, section) => ({
            id,
            read: initiallyRead,
            forceRead,
            selected: false,
            isDeleted: false,
            isRemoving: false,
            isDisabled: false,
            section,

            markRead() {
                this.read = true;
            },

        })
    );
}
