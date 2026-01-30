# Android App API Dokumentation

Die REST API ist vollständig für die Nutzung durch eine Android App vorbereitet.

## Basis URL

```
https://ihr-server.de/zeiterfassung/api/
```

## Authentifizierung

Alle API-Anfragen (außer Login) benötigen einen Authorization Header:

```
Authorization: Bearer SESSION_TOKEN
```

## API Endpoints

### 1. Login

**POST** `/auth.php?action=login`

**Request Body:**
```json
{
  "username": "admin",
  "password": "admin123"
}
```

**Response (Success):**
```json
{
  "success": true,
  "message": "Login erfolgreich",
  "data": {
    "token": "abc123...",
    "expires_at": "2024-01-01 12:00:00",
    "user": {
      "id": 1,
      "username": "admin",
      "email": "admin@example.com",
      "full_name": "Administrator"
    }
  }
}
```

**Response (Error):**
```json
{
  "success": false,
  "error": "Ungültige Anmeldedaten"
}
```

---

### 2. Logout

**POST** `/auth.php?action=logout`

**Headers:** `Authorization: Bearer TOKEN`

**Response:**
```json
{
  "success": true,
  "message": "Logout erfolgreich"
}
```

---

### 3. Session Check

**GET** `/auth.php?action=check`

**Headers:** `Authorization: Bearer TOKEN`

**Response:**
```json
{
  "success": true,
  "message": "Session gültig",
  "data": {
    "user": {
      "id": 1,
      "username": "admin",
      "email": "admin@example.com",
      "full_name": "Administrator"
    }
  }
}
```

---

### 4. Timer starten

**POST** `/timetrack.php?action=start`

**Headers:** `Authorization: Bearer TOKEN`

**Request Body:**
```json
{
  "location_type": "office",
  "notes": "Projektarbeit XYZ"
}
```

**location_type:** `office` oder `homeoffice`

**Response:**
```json
{
  "success": true,
  "message": "Timer gestartet",
  "data": {
    "id": 123,
    "start_time": "2024-01-01 09:00:00",
    "end_time": null,
    "location_type": "office",
    "notes": "Projektarbeit XYZ",
    "is_running": true,
    "duration_minutes": 0,
    "duration_display": "0h 0m",
    "duration_decimal": 0.0
  }
}
```

---

### 5. Timer stoppen

**POST** `/timetrack.php?action=stop`

**Headers:** `Authorization: Bearer TOKEN`

**Response:**
```json
{
  "success": true,
  "message": "Timer gestoppt",
  "data": {
    "id": 123,
    "start_time": "2024-01-01 09:00:00",
    "end_time": "2024-01-01 17:30:00",
    "location_type": "office",
    "notes": "Projektarbeit XYZ",
    "is_running": false,
    "duration_minutes": 510,
    "duration_display": "8h 30m",
    "duration_decimal": 8.5
  }
}
```

---

### 6. Aktuellen Timer abrufen

**GET** `/timetrack.php?action=current`

**Headers:** `Authorization: Bearer TOKEN`

**Response (Timer läuft):**
```json
{
  "success": true,
  "data": {
    "id": 123,
    "start_time": "2024-01-01 09:00:00",
    "end_time": null,
    "location_type": "office",
    "notes": "Projektarbeit XYZ",
    "is_running": true,
    "duration_minutes": 125,
    "duration_display": "2h 5m",
    "duration_decimal": 2.08
  }
}
```

**Response (Kein Timer läuft):**
```json
{
  "success": true,
  "data": {
    "running": false
  }
}
```

---

### 7. Zeiteinträge abrufen

**GET** `/timetrack.php?action=list&limit=20&offset=0`

**Headers:** `Authorization: Bearer TOKEN`

**Query Parameters:**
- `limit` (optional): Anzahl der Einträge (default: 100)
- `offset` (optional): Startposition (default: 0)
- `start_date` (optional): Format YYYY-MM-DD
- `end_date` (optional): Format YYYY-MM-DD

**Response:**
```json
{
  "success": true,
  "data": {
    "entries": [
      {
        "id": 123,
        "start_time": "2024-01-01 09:00:00",
        "end_time": "2024-01-01 17:30:00",
        "location_type": "office",
        "notes": "Projektarbeit XYZ",
        "is_running": false,
        "duration_minutes": 510,
        "duration_display": "8h 30m",
        "duration_decimal": 8.5
      }
    ],
    "count": 1
  }
}
```

---

### 8. Statistiken abrufen

**GET** `/timetrack.php?action=stats&period=week`

**Headers:** `Authorization: Bearer TOKEN`

**Query Parameters:**
- `period`: `week`, `month`, oder `year`

**Response:**
```json
{
  "success": true,
  "data": {
    "period": "week",
    "summary": {
      "total_entries": 5,
      "total_hours": "42h 30m",
      "total_decimal_hours": 42.5,
      "office_hours": "25h 0m",
      "homeoffice_hours": "17h 30m"
    },
    "daily": [
      {
        "date": "2024-01-01",
        "entries": 1,
        "total_hours": "8h 30m",
        "total_decimal_hours": 8.5,
        "office_minutes": 510,
        "homeoffice_minutes": 0
      }
    ]
  }
}
```

---

### 9. Eintrag löschen

**POST/DELETE** `/timetrack.php?action=delete&id=123`

**Headers:** `Authorization: Bearer TOKEN`

**Response:**
```json
{
  "success": true,
  "message": "Eintrag gelöscht"
}
```

---

## Fehler Handling

Alle Fehler folgen diesem Format:

```json
{
  "success": false,
  "error": "Fehlermeldung hier"
}
```

**HTTP Status Codes:**
- `200` - OK
- `400` - Bad Request (z.B. ungültige Parameter)
- `401` - Unauthorized (nicht angemeldet / Token ungültig)
- `403` - Forbidden (Benutzer deaktiviert)
- `404` - Not Found
- `405` - Method Not Allowed

---

## Android Integration Beispiel (Kotlin)

### API Service mit Retrofit

```kotlin
interface TimeTrackingAPI {
    @POST("auth.php?action=login")
    suspend fun login(@Body credentials: LoginRequest): Response<LoginResponse>

    @POST("auth.php?action=logout")
    suspend fun logout(@Header("Authorization") token: String): Response<BaseResponse>

    @POST("timetrack.php?action=start")
    suspend fun startTimer(
        @Header("Authorization") token: String,
        @Body data: StartTimerRequest
    ): Response<TimeEntryResponse>

    @POST("timetrack.php?action=stop")
    suspend fun stopTimer(@Header("Authorization") token: String): Response<TimeEntryResponse>

    @GET("timetrack.php?action=current")
    suspend fun getCurrentTimer(@Header("Authorization") token: String): Response<TimeEntryResponse>

    @GET("timetrack.php?action=list")
    suspend fun getEntries(
        @Header("Authorization") token: String,
        @Query("limit") limit: Int,
        @Query("offset") offset: Int
    ): Response<EntriesResponse>

    @GET("timetrack.php?action=stats")
    suspend fun getStats(
        @Header("Authorization") token: String,
        @Query("period") period: String
    ): Response<StatsResponse>
}
```

### Data Classes

```kotlin
data class LoginRequest(
    val username: String,
    val password: String
)

data class LoginResponse(
    val success: Boolean,
    val message: String?,
    val data: LoginData?,
    val error: String?
)

data class LoginData(
    val token: String,
    val expires_at: String,
    val user: User
)

data class User(
    val id: Int,
    val username: String,
    val email: String,
    val full_name: String
)

data class StartTimerRequest(
    val location_type: String,
    val notes: String
)

data class TimeEntry(
    val id: Int,
    val start_time: String,
    val end_time: String?,
    val location_type: String,
    val notes: String?,
    val is_running: Boolean,
    val duration_minutes: Int,
    val duration_display: String,
    val duration_decimal: Double
)
```

---

## Sicherheit

- Verwenden Sie HTTPS in Produktion!
- Speichern Sie den Token sicher (z.B. EncryptedSharedPreferences)
- Token läuft nach 24 Stunden ab
- Implementieren Sie Token-Refresh oder erneutes Login

---

## Testing

Für Tests können Sie Tools wie Postman oder Insomnia verwenden:

1. Login durchführen und Token speichern
2. Token in allen weiteren Requests im Authorization Header nutzen
3. Timer-Funktionen testen

---

## Support

Bei Fragen zur API-Integration erstellen Sie bitte ein Issue im Repository.
