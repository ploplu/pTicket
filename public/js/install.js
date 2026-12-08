// Shows only the fields relevant to the selected database driver.
(function () {
    const select = document.getElementById('driver');
    if (!select) return;

    const sync = () => {
        document.querySelectorAll('[data-driver]').forEach((section) => {
            const active = section.dataset.driver === select.value;
            section.hidden = !active;
            section.querySelectorAll('input').forEach((input) => { input.disabled = !active; });
        });
    };

    select.addEventListener('change', sync);
    sync();
})();
