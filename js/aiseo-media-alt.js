/* global wp */
document.addEventListener('click', async function (event) {
    const button = event.target.closest('.aiseo-media-alt button');
    if (!button) {
        return;
    }
    const container = button.parentElement;
    const input = container.querySelector('textarea');
    const status = container.querySelector('[role="status"]');
    const alt = input.value.trim();
    if (!alt) {
        input.focus();
        return;
    }
    button.disabled = true;
    try {
        const media = await wp.apiFetch({
            path: '/wp/v2/media/' + encodeURIComponent(button.dataset.image),
            method: 'POST',
            data: { alt_text: alt }
        });
        container.textContent = media.alt_text;
    } catch (error) {
        status.textContent = error.message || wp.i18n.__('Could not save alt text.', 'seo-wordpress');
        button.disabled = false;
    }
});
