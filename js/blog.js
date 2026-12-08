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
        }).replace('.', '').toUpperCase();
    }

    var posts = [];
    var currentPage = 1;
    var pageSize = 4;

    function videoTrigger(record, title, content, className) {
        return '<a href="#legal-video-modal" class="' + className +
            '" data-toggle="modal" data-video="' + text(record.video) +
            '" data-video-title="' + text(record.title || '') + '" aria-label="' + text(title) + '">' +
            content + '</a>';
    }

    function prepareVideoPreviews(container) {
        container.querySelectorAll('.blog-video-preview').forEach(function (video) {
            function seekPreviewFrame() {
                if (!isFinite(video.duration) || video.duration <= 0) return;
                video.currentTime = Math.min(4, video.duration / 2);
            }

            video.addEventListener('loadedmetadata', seekPreviewFrame, { once: true });
            video.addEventListener('seeked', function () {
                video.pause();
            }, { once: true });
            if (video.readyState >= 1) seekPreviewFrame();
        });
    }

    function renderPagination() {
        var navigation = document.getElementById('blog-pagination');
        var list = navigation ? navigation.querySelector('.pagination') : null;
        if (!navigation || !list) return;

        var pageCount = Math.ceil(posts.length / pageSize);
        if (pageCount <= 1) {
            navigation.hidden = true;
            list.innerHTML = '';
            return;
        }

        var items = [];
        items.push('<li' + (currentPage === 1 ? ' class="disabled"' : '') + '><a href="#blog" data-blog-page="' +
            (currentPage - 1) + '" aria-label="Página anterior">&laquo;</a></li>');
        for (var page = 1; page <= pageCount; page += 1) {
            items.push('<li' + (page === currentPage ? ' class="active"' : '') + '><a href="#blog" data-blog-page="' +
                page + '"' + (page === currentPage ? ' aria-current="page"' : '') +
                ' aria-label="Página ' + page + '">' + page + '</a></li>');
        }
        items.push('<li' + (currentPage === pageCount ? ' class="disabled"' : '') + '><a href="#blog" data-blog-page="' +
            (currentPage + 1) + '" aria-label="Página siguiente">&raquo;</a></li>');
        list.innerHTML = items.join('');
        navigation.hidden = false;
    }

    function renderPosts() {
        var container = document.getElementById('blog-post-list');
        if (!container) return;

        if (!posts.length) {
            container.innerHTML = '<div class="col-md-12"><p>No hay publicaciones disponibles.</p></div>';
            renderPagination();
            return;
        }

        var start = (currentPage - 1) * pageSize;
        container.innerHTML = posts.slice(start, start + pageSize).map(function (record) {
            var categoryClass = text(record.category_class || 'c1');
            var category = text(record.category || 'General');
            var title = text(record.title || '');
            var description = text(record.description || '');
            var author = text(record.author || 'Wiesse & Consultores');
            var authorImage = text(record.author_image || './images/staff/h3-team1.jpg');
            var comments = Number(record.comments);
            var commentCount = isNaN(comments) ? 0 : comments;
            var target = record.link || '#';
            var media;

            if (record.type === 'video' && record.video) {
                media = videoTrigger(record, 'Reproducir video: ' + title,
                    '<video class="blog-video-preview" muted playsinline preload="metadata" tabindex="-1" aria-hidden="true">' +
                    '<source src="' + text(record.video) + '" type="video/mp4">' +
                    '</video><span class="blog-video-shade" aria-hidden="true"></span>' +
                    '<span class="blog-video-play"><i class="fas fa-play" aria-hidden="true"></i></span>', 'blog-video-launch');
            } else {
                media = '<img src="' + text(record.image || './images/blog/h3citynews-1.jpg') +
                    '" alt="' + title + '">';
            }

            var titleLink = record.type === 'video' && record.video
                ? videoTrigger(record, 'Reproducir video: ' + title, title, '')
                : '<a href="' + text(target) + '">' + title + '</a>';
            var footerLink = record.type === 'video' && record.video
                ? videoTrigger(record, 'Reproducir video: ' + title,
                    '<i class="fas fa-arrow-right" aria-hidden="true"></i>', '')
                : '<a href="' + text(target) + '"><i class="fas fa-arrow-right" aria-hidden="true"></i></a>';

            return '<div class="col-md-3 col-sm-6">' +
                '<div class="news-box">' +
                '<div class="new-thumb"><span class="cat ' + categoryClass + '">' + category + '</span>' + media + '</div>' +
                '<div class="new-txt">' +
                '<ul class="news-meta">' +
                '<li>' + text(dateLabel(record.published_at)) + '</li>' +
                '<li>' + commentCount + ' comentarios</li>' +
                '</ul>' +
                '<h6>' + titleLink + '</h6>' +
                '<p>' + description + '</p>' +
                '</div>' +
                '<div class="news-box-f"><img src="' + authorImage + '" alt=""> ' + author +
                footerLink + '</div>' +
                '</div>' +
                '</div>';
        }).join('');
        prepareVideoPreviews(container);
        renderPagination();
    }

    document.addEventListener('click', function (event) {
        var link = event.target.closest('[data-blog-page]');
        if (!link) return;
        event.preventDefault();

        var requestedPage = Number(link.getAttribute('data-blog-page'));
        var pageCount = Math.ceil(posts.length / pageSize);
        if (!Number.isInteger(requestedPage) || requestedPage < 1 || requestedPage > pageCount ||
            requestedPage === currentPage) return;

        currentPage = requestedPage;
        renderPosts();
    });

    function initialize() {
        var section = document.getElementById('blog');
        if (!section) return;

        fetch('./api/blog-posts.php?limit=500', {
            cache: 'no-store'
        })
            .then(function (response) {
                if (!response.ok) throw new Error('No se pudo cargar el blog');
                return response.json();
            })
            .then(function (result) {
                posts = Array.isArray(result.data) ? result.data : [];
                renderPosts();
            })
            .catch(function (error) {
                var container = document.getElementById('blog-post-list');
                if (container) {
                    container.innerHTML = '<div class="col-md-12"><p>' + text(error.message) + '</p></div>';
                }
            });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
})();
