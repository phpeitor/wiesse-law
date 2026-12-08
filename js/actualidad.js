(function () {
    'use strict';

    function text(value) {
        var node = document.createElement('span');
        node.textContent = value == null ? '' : String(value);
        return node.innerHTML;
    }

    function dateLabel(value) {
        var date = new Date(value);
        if (isNaN(date.getTime())) return '';
        return date.toLocaleDateString('es-PE', {
            day: '2-digit',
            month: 'short',
            year: 'numeric'
        }).replace('.', '');
    }

    function timeLabel(value) {
        var date = new Date(value);
        if (isNaN(date.getTime())) return '';
        return date.toLocaleTimeString('es-PE', {
            hour: '2-digit',
            minute: '2-digit'
        });
    }

    function renderList(container, records, action) {
        if (!container) return;
        if (!records.length) {
            container.innerHTML = action === 'Reservar'
                ? '<p>No hay reuniones confirmadas.</p>'
                : '<p>No hay próximos eventos publicados.</p>';
            return;
        }

        container.innerHTML = records.map(function (record) {
            var image = record.thumbnail || (action === 'Reservar'
                ? './images/reuniones/upce-2.jpg'
                : './images/meet/upce-1.jpg');
            return '<ul class="event-list">' +
                '<li><strong class="edate">' + text(dateLabel(record.start_at)) + '</strong>' +
                '<strong class="etime">' + text(timeLabel(record.start_at)) + '</strong></li>' +
                '<li><img src="' + text(image) + '" alt=""></li>' +
                '<li class="el-title"><h6><a href="#">' + text(record.title) + '</a></h6>' +
                '<p><i class="fas fa-map-marker-alt"></i> ' +
                text(record.location || 'Chiclayo, Perú') + '</p></li>' +
                '<li><a href="#" data-calendify-link class="joinnow">' + action + '</a></li>' +
                '</ul>';
        }).join('');
    }

    function renderSlider(records) {
        var slider = document.getElementById('actualidad-event-slider');
        var nav = document.getElementById('actualidad-event-slider-nav');
        if (!slider || !nav) return;

        slider.innerHTML = records.map(function (record) {
            var image = record.image || './images/meet/rec-event1.jpg';
            var photos = record.photos ? '<li><i class="fas fa-image"></i> ' + text(record.photos) + ' fotos</li>' : '';
            var videos = record.videos ? '<li><i class="fas fa-play-circle"></i> ' + text(record.videos) + ' videos</li>' : '';

            return '<div class="event-big">' +
                '<div class="event-cap">' +
                '<h5><a href="#">' + text(record.title) + '</a></h5>' +
                '<ul>' + photos + videos + '</ul>' +
                '<p>' + text(record.description) + '</p>' +
                '</div>' +
                '<img src="' + text(image) + '" alt="' + text(record.title) + '">' +
                '</div>';
        }).join('');

        nav.innerHTML = records.map(function (record) {
            var image = record.image || record.thumbnail || './images/meet/rec-event-small1.jpg';
            return '<div><img src="' + text(image) + '" alt="' + text(record.title) + '"></div>';
        }).join('');
    }

    function loadCalendify() {
        fetch('./api/config.php')
            .then(function (response) {
                return response.ok ? response.json() : null;
            })
            .then(function (config) {
                if (!config || !config.calendifyUrl) return;
                document.querySelectorAll('#actualidad [data-calendify-link]').forEach(function (link) {
                    link.href = config.calendifyUrl;
                    link.target = '_blank';
                });
            })
            .catch(function () {});
    }

    function initialize() {
        var section = document.getElementById('actualidad');
        if (!section) return;

        fetch('./api/meetings-events.php?limit=500', {
            cache: 'no-store'
        })
            .then(function (response) {
                if (!response.ok) throw new Error('No se pudo cargar eventos y reuniones');
                return response.json();
            })
            .then(function (result) {
                var records = Array.isArray(result.data) ? result.data : [];
                var events = records.filter(function (record) {
                    return record.type === 'evento';
                });
                var meetings = records.filter(function (record) {
                    return record.type === 'reunion';
                });

                renderSlider(events.slice(0, 4));
                renderList(document.getElementById('actualidad-event-list'), events, 'Inscribirse');
                renderList(document.getElementById('actualidad-meeting-list'), meetings, 'Reservar');
                loadCalendify();

                if (window.jQuery && events.length) {
                    var $slider = window.jQuery('.recent-event-slider');
                    var $nav = window.jQuery('.recent-event-slider-nav');
                    if ($slider.hasClass('slick-initialized')) $slider.slick('unslick');
                    if ($nav.hasClass('slick-initialized')) $nav.slick('unslick');

                    $slider.slick({
                        slidesToShow: 1,
                        slidesToScroll: 1,
                        arrows: false
                    });
                    $nav.slick({
                        slidesToShow: 4,
                        slidesToScroll: 1,
                        asNavFor: '.recent-event-slider',
                        dots: false,
                        centerMode: false,
                        focusOnSelect: true
                    });
                }
            })
            .catch(function (error) {
                var eventList = document.getElementById('actualidad-event-list');
                var meetingList = document.getElementById('actualidad-meeting-list');
                if (eventList) eventList.innerHTML = '<p>' + text(error.message) + '</p>';
                if (meetingList) meetingList.innerHTML = '<p>No se pudieron cargar las reuniones.</p>';
            });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
})();
