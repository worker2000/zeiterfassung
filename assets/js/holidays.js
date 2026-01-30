/* ========================================
   Feiertage-Verwaltung
   ======================================== */

let currentHolidayYear = new Date().getFullYear();
let editingHolidayId = null;

/**
 * Feiertage laden
 */
async function loadHolidays() {
    const container = document.getElementById('holidaysList');

    if (!container) {
        console.error('holidaysList container not found');
        return;
    }

    const yearSelect = document.getElementById('holidayYearSelect');
    const stateSelect = document.getElementById('holidayStateSelect');

    if (!yearSelect || !stateSelect) {
        console.error('Year or state select not found');
        container.innerHTML = '<p style="text-align: center; color: red; padding: 20px;">Fehler: Formularelemente nicht gefunden</p>';
        return;
    }

    const year = yearSelect.value;
    const state = stateSelect.value;

    container.innerHTML = '<div class="loading">Lädt...</div>';

    try {
        // Prüfe ob authToken vorhanden ist
        if (typeof authToken === 'undefined' || !authToken) {
            container.innerHTML = '<p style="text-align: center; color: red; padding: 20px;">Fehler: Nicht authentifiziert</p>';
            return;
        }

        let url = API_BASE + 'holidays.php?action=list&year=' + year;
        if (state) {
            url += '&state=' + state;
        }

        console.log('Loading holidays from:', url);

        const response = await fetch(url, {
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });

        console.log('Response status:', response.status);

        const data = await response.json();
        console.log('Response data:', data);

        if (data.success) {
            const holidays = data.data.holidays;

            if (holidays.length === 0) {
                container.innerHTML = '<p style="text-align: center; color: #999; padding: 20px;">Keine Feiertage gefunden</p>';
                return;
            }

            container.innerHTML = '';

            // Erstelle Tabelle
            const table = document.createElement('table');
            table.className = 'holidays-table';
            table.innerHTML = `
                <thead>
                    <tr>
                        <th>Datum</th>
                        <th>Name</th>
                        <th>Bundesland</th>
                        <th>Wiederkehrend</th>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                </tbody>
            `;

            const tbody = table.querySelector('tbody');

            holidays.forEach(holiday => {
                const row = document.createElement('tr');
                const date = new Date(holiday.holiday_date + 'T00:00:00');
                const formattedDate = date.toLocaleDateString('de-DE', {
                    weekday: 'short',
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit'
                });

                const stateName = holiday.state || 'Bundesweit';
                const recurringText = holiday.is_recurring ? '✅ Ja' : '❌ Nein';

                row.innerHTML = `
                    <td>${formattedDate}</td>
                    <td>${escapeHtml(holiday.name)}</td>
                    <td>${stateName}</td>
                    <td>${recurringText}</td>
                    <td>
                        <button class="btn btn-small btn-danger" onclick="openDeleteHolidayModal(${holiday.id})">🗑️ Löschen</button>
                    </td>
                `;

                tbody.appendChild(row);
            });

            container.appendChild(table);

        } else {
            // Detaillierte Fehleranzeige
            let errorHtml = '<div style="text-align: center; color: red; padding: 20px;">';
            errorHtml += '<h4>Fehler beim Laden der Feiertage</h4>';
            errorHtml += '<p><strong>Fehlermeldung:</strong> ' + (data.error || 'Unbekannter Fehler') + '</p>';

            if (data.error_code) {
                errorHtml += '<p><strong>Fehlercode:</strong> ' + data.error_code + '</p>';
            }

            if (data.details) {
                errorHtml += '<div style="margin-top: 10px; text-align: left; background: #fff3cd; padding: 10px; border-radius: 4px;">';
                errorHtml += '<strong>Details:</strong><br>';
                errorHtml += '<pre style="font-size: 12px; overflow-x: auto;">' + JSON.stringify(data.details, null, 2) + '</pre>';
                errorHtml += '</div>';
            }

            errorHtml += '</div>';
            container.innerHTML = errorHtml;
        }
    } catch (error) {
        console.error('Fehler beim Laden der Feiertage:', error);
        console.error('Error stack:', error.stack);

        let errorHtml = '<div style="text-align: center; color: red; padding: 20px;">';
        errorHtml += '<h4>Verbindungsfehler</h4>';
        errorHtml += '<p><strong>Fehlermeldung:</strong> ' + error.message + '</p>';
        errorHtml += '<p><strong>Fehlertyp:</strong> ' + error.name + '</p>';

        if (error.stack) {
            errorHtml += '<div style="margin-top: 10px; text-align: left; background: #f8d7da; padding: 10px; border-radius: 4px;">';
            errorHtml += '<strong>Stack Trace:</strong><br>';
            errorHtml += '<pre style="font-size: 11px; overflow-x: auto;">' + error.stack + '</pre>';
            errorHtml += '</div>';
        }

        errorHtml += '</div>';
        container.innerHTML = errorHtml;
    }
}

/**
 * Jahr wechseln
 */
function changeHolidayYear(year) {
    currentHolidayYear = parseInt(year);
    document.getElementById('holidaysYear').textContent = year;
    loadHolidays();
}

/**
 * Add Holiday Modal öffnen
 */
function openAddHolidayModal() {
    editingHolidayId = null;
    document.getElementById('holidayModalTitle').textContent = 'Feiertag hinzufügen';
    document.getElementById('holidayName').value = '';
    document.getElementById('holidayDate').value = '';
    document.getElementById('holidayState').value = '';
    document.getElementById('holidayRecurring').checked = false;
    document.getElementById('holidayModalError').style.display = 'none';
    document.getElementById('holidayModal').style.display = 'flex';

    setTimeout(() => document.getElementById('holidayName').focus(), 100);
}

/**
 * Holiday Modal schließen
 */
function closeHolidayModal() {
    document.getElementById('holidayModal').style.display = 'none';
    editingHolidayId = null;
}

/**
 * Feiertag speichern
 */
async function saveHoliday() {
    const name = document.getElementById('holidayName').value.trim();
    const date = document.getElementById('holidayDate').value;
    const state = document.getElementById('holidayState').value;
    const isRecurring = document.getElementById('holidayRecurring').checked;
    const errorDiv = document.getElementById('holidayModalError');

    errorDiv.style.display = 'none';

    if (!name) {
        errorDiv.textContent = 'Bitte Name eingeben';
        errorDiv.style.display = 'block';
        return;
    }

    if (!date) {
        errorDiv.textContent = 'Bitte Datum auswählen';
        errorDiv.style.display = 'block';
        return;
    }

    try {
        const action = editingHolidayId ? 'update' : 'add';
        const payload = {
            name: name,
            holiday_date: date,
            is_recurring: isRecurring,
            state: state || null
        };

        if (editingHolidayId) {
            payload.id = editingHolidayId;
        }

        const response = await fetch(API_BASE + 'holidays.php?action=' + action, {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + authToken,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(payload)
        });

        const data = await response.json();

        if (data.success) {
            closeHolidayModal();
            showToast(editingHolidayId ? 'Feiertag aktualisiert' : 'Feiertag hinzugefügt', 'success');
            loadHolidays();
        } else {
            errorDiv.textContent = data.error || 'Fehler beim Speichern';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        console.error('Fehler beim Speichern:', error);
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
}

/**
 * Delete Holiday Modal öffnen
 */
function openDeleteHolidayModal(id) {
    editingHolidayId = id;
    document.getElementById('deleteHolidayModalError').style.display = 'none';
    document.getElementById('deleteHolidayModal').style.display = 'flex';
}

/**
 * Delete Holiday Modal schließen
 */
function closeDeleteHolidayModal() {
    document.getElementById('deleteHolidayModal').style.display = 'none';
    editingHolidayId = null;
}

/**
 * Feiertag löschen bestätigen
 */
async function confirmDeleteHoliday() {
    const errorDiv = document.getElementById('deleteHolidayModalError');
    errorDiv.style.display = 'none';

    try {
        const response = await fetch(API_BASE + 'holidays.php?action=delete', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + authToken,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ id: editingHolidayId })
        });

        const data = await response.json();

        if (data.success) {
            closeDeleteHolidayModal();
            showToast('Feiertag gelöscht', 'success');
            loadHolidays();
        } else {
            errorDiv.textContent = data.error || 'Fehler beim Löschen';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        console.error('Fehler beim Löschen:', error);
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
}
