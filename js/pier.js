(() => {
    const slider = document.getElementById('rev-slider2');
    if (!slider) return;

    // Revolution replaces the original image during initialization.
    const ready = new MutationObserver(attach);
    ready.observe(slider, { childList: true, subtree: true });
    attach();

    function attach() {
        const background = slider.querySelector('.tp-bgimg[src*="h3-slide2"]');
        if (!background) return;
        ready.disconnect();
        const photo = new Image();
        photo.onload = () => animate(background, photo);
        photo.src = background.getAttribute('src');
    }

    function animate(background, photo) {
        const slide = background.closest('li');
        const canvas = document.createElement('canvas');
        canvas.className = 'pier-scene';
        canvas.setAttribute('aria-hidden', 'true');
        canvas.width = photo.width;
        canvas.height = photo.height;
        const ctx = canvas.getContext('2d');
        if (!ctx || !slide) return;
        background.appendChild(canvas);
        new ResizeObserver(([entry]) => {
            const {width, height} = entry.contentRect;
            const scale = Math.max(width / photo.width, height / photo.height);
            canvas.style.width = photo.width * scale + 'px';
            canvas.style.height = photo.height * scale + 'px';
        }).observe(background);

        const motion = matchMedia('(prefers-reduced-motion: no-preference)');
        let visible = false, frame = 0, last = 0, time = 0;
        function sync() {
            const running = visible && motion.matches && !document.hidden &&
                slide.matches('.processing-revslide, .active-revslide');
            canvas.hidden = !running;
            if (running && !frame) {
                last = performance.now();
                frame = requestAnimationFrame(draw);
            } else if (!running) {
                cancelAnimationFrame(frame);
                frame = 0;
            }
        }
        new IntersectionObserver(([entry]) => {
            visible = entry.isIntersecting;
            sync();
        }).observe(slider);
        new MutationObserver(sync).observe(slide, { attributes: true, attributeFilter: ['class'] });
        document.addEventListener('visibilitychange', sync);
        motion.addEventListener('change', sync);

        function draw(now) {
            frame = requestAnimationFrame(draw);
            if (now - last < 32) return;
            time += Math.min(now - last, 80) / 1000;
            last = now;
            ctx.clearRect(0, 300, 1100, 220);
            water(ctx, photo, time);
            // Stagger the walkers so they enter and exit at opposite ends.
            walker(ctx, time, 146, 1, 1.06);
            walker(ctx, time, 186, 1, .97);
            walker(ctx, time, 505, -1, 1.12);
            walker(ctx, time, 917, -1, 1.02);

            // Preserve the dark foreground railing where it crosses the walkers.
            ctx.globalCompositeOperation = 'darken';
            ctx.drawImage(photo, 0, 300, 1020, 220, 0, 300, 1020, 220);
            ctx.globalCompositeOperation = 'source-over';
        }
    }

    // Sample the original pixels in narrow columns. The foam and wet sand
    // follow the breaking wave with a delay. Keep the pilings and horizon fixed.
    function water(ctx, photo, time) {
        for (let x = 0; x < photo.width; x += 8) {
            const start = Math.round(Math.max(561, 646 - x * .061));
            const crest = Math.round(643 + x * .049);
            const shore = Math.round(729 + x * .045);
            const phase = time * 1.65 - x * .0016 + .3 * Math.sin(x * .009);
            const swell = 4 * Math.sin(phase * 1.8) + 1.6 * Math.sin(time * 4 + x * .034);
            const surge = 12 * Math.sin(phase) + 3 * Math.sin(phase * 2 + x * .012);
            const wash = 15 * Math.sin(phase - 1.15);
            let y = start, source = start;
            function band(end, offset) {
                ctx.drawImage(photo, x, source, 8, end - offset - source, x, y, 8, end - y);
                y = end;
                source = end - offset;
            }
            band(Math.round((start + crest) / 2), swell * Math.min(1, x / 420));
            band(crest + 20, surge * Math.min(1, x / 350));
            band(shore, wash);
            band(873, 0);
        }
    }

    function walker(ctx, time, initial, direction, period) {
        const progress = (initial + 40) / 1040 + direction * time / (period * 37);
        // Perspective projection slows each stride toward the far end.
        const p = progress - Math.floor(progress);
        const x = 1040 * p * (1.44 - .44 * p) - 40;
        const stride = time * 2 * Math.PI / period + initial;
        const scale = (1.44 - .88 * p) * .77;
        ctx.save();
        ctx.translate(x, 385 + .106 * x);
        ctx.scale(direction * scale, scale);
        ctx.globalAlpha = Math.min(1, (1000 - x) / 110) * .96;
        ctx.fillStyle = ctx.strokeStyle = '#190d14';
        ctx.lineCap = ctx.lineJoin = 'round';
        const hip = -28 + Math.abs(Math.sin(stride)) * 1.7;
        function limb(x1, y1, x2, y2, x3, y3, width) {
            ctx.lineWidth = width;
            ctx.beginPath();
            ctx.moveTo(x1, y1);
            ctx.lineTo(x2, y2);
            ctx.lineTo(x3, y3);
            ctx.stroke();
        }
        for (const side of [-1, 1]) {
            const swing = side * Math.sin(stride);
            const lift = Math.max(0, side * Math.cos(stride));
            const foot = swing * 10;
            const ankle = -3 - 5 * lift;
            limb(0, hip, foot * .5 + 5 * lift, hip / 2, foot, ankle, 4.6);
            limb(foot, ankle, foot + 1, ankle + 1, foot + 4, ankle + 1, 3);
            limb(1, hip - 15, -6 * swing, hip - 6, 4 - 11 * swing, hip + 1, 3.5);
        }
        limb(0, hip - 2, 0, hip - 10, 1, hip - 16, 11);
        ctx.beginPath();
        ctx.ellipse(2, hip - 25, 4.6, 5.7, -.1, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();
    }
})();
