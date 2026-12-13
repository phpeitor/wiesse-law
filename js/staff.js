(function () {
    'use strict';

    function text(value) {
        var node = document.createElement('span');
        node.textContent = value == null ? '' : String(value);
        return node.innerHTML;
    }

    function renderLinks(record) {
        var links = [];
        if (record.linkedin) {
            links.push('<li><a href="' + text(record.linkedin) + '" target="_blank" rel="noopener" aria-label="LinkedIn"><i class="fab fa-linkedin-in"></i></a></li>');
        }
        if (record.whatsapp) {
            links.push('<li><a href="' + text(record.whatsapp) + '" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></a></li>');
        }
        if (record.email) {
            links.push('<li><a href="mailto:' + text(record.email) + '" aria-label="Correo electrónico"><i class="fas fa-envelope"></i></a></li>');
        }
        return links.length ? '<ul><li><strong>Conectar:</strong></li>' + links.join('') + '</ul>' : '';
    }

    function prepareLibrary(card) {
        var photo = card.querySelector('img');
        var scene = document.createElement('span');
        scene.className = 'staff-library';
        scene.setAttribute('aria-hidden', 'true');
        var plane = document.createElement('span');
        var shelves = photo.cloneNode(false);
        shelves.alt = '';
        plane.appendChild(shelves);
        scene.appendChild(plane);
        card.appendChild(scene);
    }

    function arrangeStaff(slider, count) {
        var mobile = window.matchMedia('(max-width: 599px)');
        var $slider = window.jQuery && window.jQuery(slider);
        function layout() {
            var overflow = count > (mobile.matches ? 1 : 2);
            var carousel = overflow && $slider && $slider.owlCarousel;
            var loaded = slider.classList.contains('owl-loaded');
            if (!carousel && loaded) $slider.trigger('destroy.owl.carousel');
            slider.classList.toggle('staff-grid', !carousel);
            if (carousel && !loaded) {
                $slider.owlCarousel({
                    loop: false,
                    rewind: false,
                    margin: 30,
                    dots: false,
                    nav: true,
                    responsive: { 0: { items: 1 }, 600: { items: 2 } }
                });
            }
        }
        layout();
        if (count === 2) mobile.addEventListener('change', layout);
    }

    function libraryMotion(slider) {
        var tween = window.punchgs && window.punchgs.TweenLite;
        var motion = window.matchMedia('(prefers-reduced-motion: no-preference)');
        var poses = new WeakMap();
        function move(event) {
            if (!motion.matches || event.pointerType === 'touch') return;
            var card = event.target.closest('.h3-team-box');
            if (!card) return;
            var reset = event.type === 'pointerout';
            if (reset && card.contains(event.relatedTarget)) return;
            var plane = card.querySelector('.staff-library > span');
            var bounds = card.getBoundingClientRect();
            var x = reset ? 0 : (event.clientX - bounds.left) / bounds.width - .5;
            var y = reset ? 0 : (event.clientY - bounds.top) / bounds.height - .5;
            var pose = poses.get(plane) || { x: 0, y: 0 };
            poses.set(plane, pose);
            function render() {
                card.style.transform = 'perspective(950px) rotateY(' + pose.x * 9 +
                    'deg) rotateX(' + -pose.y * 7 + 'deg)';
                card.style.setProperty('--staff-light', (50 + pose.x * 95) + '%');
                plane.style.transform = 'perspective(800px) rotateY(' + pose.x * 5 +
                    'deg) rotateX(' + -pose.y * 3 + 'deg) translate3d(' +
                    -pose.x * 1.3 + '%, ' + -pose.y * .7 + '%, 0)';
            }
            if (tween) {
                tween.to(pose, .65, { x: x, y: y, overwrite: true, onUpdate: render });
            } else {
                pose.x = x;
                pose.y = y;
                render();
            }
        }
        slider.addEventListener('pointermove', move);
        slider.addEventListener('pointerout', move);
        new IntersectionObserver(function (entries) {
            slider.classList.toggle('staff-visible', entries[0].isIntersecting);
        }).observe(slider);
    }

    function initialize() {
        var slider = document.getElementById('h3team-slider');
        if (!slider) return;

        fetch('./api/staff.php?limit=500', { cache: 'no-store' })
            .then(function (response) {
                if (!response.ok) throw new Error('No se pudo cargar el equipo.');
                return response.json();
            })
            .then(function (result) {
                var records = Array.isArray(result.data) ? result.data.filter(function (record) {
                    return record.status === 'activo';
                }) : [];

                if (!records.length) {
                    slider.innerHTML = '<p>No hay miembros del equipo disponibles.</p>';
                    return;
                }

                slider.innerHTML = records.map(function (record) {
                    return '<div class="item"><div class="h3-team-box" tabindex="0">' +
                        '<div class="team-info"><h6>' + text(record.name) + '</h6>' +
                        '<strong>' + text(record.role) + '</strong>' +
                        (record.description ? '<p>' + text(record.description) + '</p>' : '') +
                        renderLinks(record) + '</div>' +
                        '<img src="' + text(record.image || './images/staff/h3-team1.jpg') + '" alt="' + text(record.name) + '">' +
                        '</div></div>';
                }).join('');

                slider.querySelectorAll('.h3-team-box').forEach(prepareLibrary);
                arrangeStaff(slider, records.length);
                libraryMotion(slider);
            })
            .catch(function (error) {
                slider.innerHTML = '<p>' + text(error.message) + '</p>';
            });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
})();
