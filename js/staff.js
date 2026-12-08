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
                    return '<div class="item"><div class="h3-team-box">' +
                        '<div class="team-info"><h6>' + text(record.name) + '</h6>' +
                        '<strong>' + text(record.role) + '</strong>' +
                        (record.description ? '<p>' + text(record.description) + '</p>' : '') +
                        renderLinks(record) + '</div>' +
                        '<img src="' + text(record.image || './images/staff/h3-team1.jpg') + '" alt="' + text(record.name) + '">' +
                        '</div></div>';
                }).join('');

                if (window.jQuery) {
                    var $slider = window.jQuery(slider);
                    if ($slider.hasClass('owl-loaded')) $slider.trigger('destroy.owl.carousel').removeClass('owl-loaded');
                    $slider.owlCarousel({
                        loop: records.length > 1,
                        margin: 30,
                        dots: false,
                        responsiveClass: true,
                        responsive: {
                            0: { items: 1, nav: true },
                            600: { items: 2, nav: true },
                            1000: { items: 2, nav: true, loop: false }
                        }
                    });
                }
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
