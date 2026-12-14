document.addEventListener('DOMContentLoaded', () => {
    const body = document.body;
    const supportsFinePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (!body.classList.contains('liquid-glass-page') || !supportsFinePointer || prefersReducedMotion) {
        return;
    }

    let pointerFrame = null;
    let cursorX = 50;
    let cursorY = 50;

    document.addEventListener('pointermove', (event) => {
        if (event.pointerType !== 'mouse') return;

        cursorX = (event.clientX / window.innerWidth) * 100;
        cursorY = (event.clientY / window.innerHeight) * 100;
        if (pointerFrame !== null) return;

        pointerFrame = window.requestAnimationFrame(() => {
            body.style.setProperty('--cursor-x', `${cursorX}%`);
            body.style.setProperty('--cursor-y', `${cursorY}%`);
            body.style.setProperty('--texture-shift-x', `${(cursorX - 50) * 0.12}px`);
            body.style.setProperty('--texture-shift-y', `${(cursorY - 50) * 0.12}px`);
            pointerFrame = null;
        });
    }, { passive: true });
});
