(function () {
    'use strict';

    var form = document.getElementById('meetings-events-form');
    var list = document.getElementById('meetings-events-list');
    var keyInput = document.getElementById('meetings-api-key');
    var feedback = document.getElementById('meetings-feedback');
    var editId = document.getElementById('meeting-record-id');
    var cancelEdit = document.getElementById('meetings-cancel');

    function apiHeaders() {
        return {
            'Content-Type': 'application/json',
            'X-API-Key': keyInput.value.trim()
        };
    }

    function setFeedback(message, isError) {
        feedback.textContent = message;
        feedback.className = isError ? 'is-error' : 'is-success';
    }

    function escapeHtml(value) {
        var node = document.createElement('span');
        node.textContent = value == null ? '' : String(value);
        return node.innerHTML;
    }

    function formatDate(value) {
        if (!value) return '';
        var date = new Date(value);
        return isNaN(date.getTime()) ? value : date.toLocaleString('es-PE');
    }

    function resetForm() {
        form.reset();
        editId.value = '';
        cancelEdit.hidden = true;
        document.getElementById('meeting-status').value = 'pendiente';
    }

    function loadRecords() {
        list.innerHTML = '<tr><td colspan="5">Cargando...</td></tr>';
        fetch('./api/meetings-events.php?limit=500', {
            headers: { 'X-API-Key': keyInput.value.trim() }
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    if (!response.ok) throw new Error(data.error || 'No se pudo cargar');
                    return data;
                });
            })
            .then(function (data) {
                if (!data.data.length) {
                    list.innerHTML = '<tr><td colspan="5">No hay registros.</td></tr>';
                    return;
                }
                list.innerHTML = data.data.map(function (record) {
                    return '<tr>' +
                        '<td>' + escapeHtml(record.type) + '</td>' +
                        '<td>' + escapeHtml(record.title) + '</td>' +
                        '<td>' + escapeHtml(formatDate(record.start_at)) + '</td>' +
                        '<td>' + escapeHtml(record.status) + '</td>' +
                        '<td>' +
                        '<button type="button" class="meeting-edit" data-id="' + escapeHtml(record.id) + '">Editar</button> ' +
                        '<button type="button" class="meeting-delete" data-id="' + escapeHtml(record.id) + '">Eliminar</button>' +
                        '</td></tr>';
                }).join('');
            })
            .catch(function (error) {
                list.innerHTML = '<tr><td colspan="5">No autorizado o almacenamiento inaccesible.</td></tr>';
                setFeedback(error.message, true);
            });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!form.checkValidity()) {
            form.reportValidity();
            setFeedback('Completa correctamente los campos obligatorios.', true);
            return;
        }

        var payload = Object.fromEntries(new FormData(form).entries());
        if (!payload.end_at) delete payload.end_at;
        var method = editId.value ? 'PUT' : 'POST';

        fetch('./api/meetings-events.php' + (editId.value ? '?id=' + encodeURIComponent(editId.value) : ''), {
            method: method,
            headers: apiHeaders(),
            body: JSON.stringify(payload)
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    if (!response.ok) throw new Error(data.error || 'No se pudo guardar');
                    return data;
                });
            })
            .then(function (data) {
                setFeedback(data.message, false);
                resetForm();
                loadRecords();
            })
            .catch(function (error) {
                setFeedback(error.message, true);
            });
    });

    list.addEventListener('click', function (event) {
        var editButton = event.target.closest('.meeting-edit');
        var deleteButton = event.target.closest('.meeting-delete');

        if (editButton) {
            var id = editButton.dataset.id;
            fetch('./api/meetings-events.php?id=' + encodeURIComponent(id), {
                headers: { 'X-API-Key': keyInput.value.trim() }
            })
                .then(function (response) {
                    return response.json().then(function (data) {
                        if (!response.ok) throw new Error(data.error || 'No se pudo leer');
                        return data.data;
                    });
                })
                .then(function (record) {
                    editId.value = record.id;
                    document.getElementById('meeting-type').value = record.type;
                    document.getElementById('meeting-title').value = record.title || '';
                    document.getElementById('meeting-start').value = record.start_at ? record.start_at.replace('Z', '') : '';
                    document.getElementById('meeting-end').value = record.end_at ? record.end_at.replace('Z', '') : '';
                    document.getElementById('meeting-location').value = record.location || '';
                    document.getElementById('meeting-organizer').value = record.organizer || '';
                    document.getElementById('meeting-contact-name').value = record.contact_name || '';
                    document.getElementById('meeting-contact-email').value = record.contact_email || '';
                    document.getElementById('meeting-contact-phone').value = record.contact_phone || '';
                    document.getElementById('meeting-image').value = record.image || '';
                    document.getElementById('meeting-thumbnail').value = record.thumbnail || '';
                    document.getElementById('meeting-photos').value = record.photos || 0;
                    document.getElementById('meeting-videos').value = record.videos || 0;
                    document.getElementById('meeting-description').value = record.description || '';
                    document.getElementById('meeting-status').value = record.status || 'pendiente';
                    cancelEdit.hidden = false;
                    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
                })
                .catch(function (error) {
                    setFeedback(error.message, true);
                });
        }

        if (deleteButton && window.confirm('¿Eliminar este registro?')) {
            var deleteId = deleteButton.dataset.id;
            fetch('./api/meetings-events.php?id=' + encodeURIComponent(deleteId), {
                method: 'DELETE',
                headers: apiHeaders()
            })
                .then(function (response) {
                    return response.json().then(function (data) {
                        if (!response.ok) throw new Error(data.error || 'No se pudo eliminar');
                        return data;
                    });
                })
                .then(function (data) {
                    setFeedback(data.message, false);
                    loadRecords();
                })
                .catch(function (error) {
                    setFeedback(error.message, true);
                });
        }
    });

    cancelEdit.addEventListener('click', resetForm);
    document.getElementById('meetings-refresh').addEventListener('click', loadRecords);
    document.getElementById('meeting-type').addEventListener('change', function () {
        document.getElementById('meeting-status').value =
            this.value === 'evento' ? 'borrador' : 'pendiente';
    });

    loadRecords();
})();
