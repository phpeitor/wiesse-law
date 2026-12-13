(() => {
    const canvas = document.querySelector('.contact-flag');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const motion = matchMedia('(prefers-reduced-motion: no-preference)');
    const flag = new Image();
    let visible = false;
    let frame = 0;
    let last = 0;
    let time = 0;

    function sync() {
        const running = visible && motion.matches && !document.hidden && flag.naturalWidth;
        canvas.hidden = !running;
        if (running && !frame) {
            last = performance.now();
            frame = requestAnimationFrame(draw);
        } else if (!running) {
            cancelAnimationFrame(frame);
            frame = 0;
        }
    }

    function draw(now) {
        frame = requestAnimationFrame(draw);
        if (now - last < 32) return;
        time += Math.min(now - last, 80) / 1000;
        last = now;
        const { width, height } = canvas;
        const wind = time * 1.55 + .32 * Math.sin(time * .8);
        const light = ctx.createLinearGradient(0, 0, width, -height * .32);

        // Anchor the cloth at the left edge and fade the waves before the columns.
        for (let x = 0; x < width * .64; x += 4) {
            const u = x / width;
            const envelope = Math.min(1, u * 6, (.64 - u) * 9);
            const phase = 22 * u - wind;
            const fold = .72 * Math.sin(phase) + .28 * Math.sin(2.2 * phase + time * .55);
            const inset = 13 * envelope;
            ctx.drawImage(flag, x, inset * (1 + fold), 4, height - 2 * inset,
                x, 0, 4, height);
        }

        // Light follows the slope of the fabric rather than the crest.
        for (let i = 0; i <= 64; i++) {
            const u = i / 100;
            const shade = Math.min(1, u * 6, (.64 - u) * 9) *
                (.13 * Math.cos(22 * u - wind) + .05 * Math.cos(48.4 * u - 2.2 * wind + time * .55));
            light.addColorStop(u, shade > 0 ? 'rgba(255,224,203,' + shade + ')' :
                'rgba(21,4,37,' + -shade + ')');
        }
        ctx.fillStyle = light;
        ctx.fillRect(0, 0, width * .64, height);
    }

    flag.onload = () => {
        canvas.width = flag.naturalWidth;
        canvas.height = flag.naturalHeight;
        ctx.drawImage(flag, 0, 0);
        sync();
    };
    flag.src = './images/subheaderbg.jpg';
    new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        sync();
    }).observe(canvas.parentElement);
    motion.addEventListener('change', sync);
    document.addEventListener('visibilitychange', sync);
})();
