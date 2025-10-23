# Theme Selector Implementation

## Übersicht

Die Theme-Auswahl wurde erfolgreich in die React-basierte Admin-Oberfläche integriert. Benutzer können jetzt aus 10 vordefinierten Farbthemen wählen.

## Komponenten

### 1. Backend (PHP)

**includes/themes.php**
- `dcb_get_color_themes()` - Gibt alle verfügbaren Themes zurück
- `dcb_get_theme($theme_id)` - Gibt ein spezifisches Theme zurück
- `dcb_get_active_theme()` - Gibt das aktive Theme zurück
- `dcb_generate_theme_css($theme_id)` - Generiert CSS für ein Theme

**dual-chatbot-plugin.php**
- `OPTION_COLOR_THEME` - Konstante für die Option
- Theme-Daten werden über `wp_localize_script` an JavaScript übergeben:
  - `colorThemes` - Alle verfügbaren Themes
  - `activeTheme` - Das aktive Theme

**includes/rest-api.php**
- `handle_get_settings()` - Gibt `colorTheme` zurück
- `handle_update_settings()` - Speichert `colorTheme` mit Validierung

### 2. Frontend (React)

**assets/js/admin.js**

Die Theme-Auswahl wurde als neue Card in den BrandingTab integriert:

```javascript
// Theme Selection Card
e(Card, {},
    e(CardHeader, {}, e('strong', null, __('Farbthema', 'dual-chatbot'))),
    e(CardBody, {},
        // Beschreibung
        e('div', { style: { marginBottom: '16px' } },
            e('p', { ... }, 
                __('Wählen Sie ein vordefiniertes Farbthema oder passen Sie die Farben manuell an.', 'dual-chatbot')
            )
        ),
        // Theme Grid
        e('div', { className: 'dcb-theme-grid', ... },
            // Map über alle Themes
            Object.keys(window.dualChatbotAdmin.colorThemes).map(function(themeKey) {
                var theme = window.dualChatbotAdmin.colorThemes[themeKey];
                var isActive = localData.colorTheme === themeKey;
                
                return e('div', {
                    className: 'dcb-theme-card' + (isActive ? ' active' : ''),
                    onClick: function() {
                        updateField('colorTheme', themeKey);
                        // Apply theme colors immediately
                        if (theme.colors) {
                            Object.keys(theme.colors).forEach(function(colorKey) {
                                updateField(colorKey, theme.colors[colorKey]);
                            });
                        }
                    }
                },
                    // Theme Name
                    e('div', { ... }, theme.name),
                    // Theme Preview (Color Bars)
                    e('div', { className: 'dcb-theme-preview', ... },
                        theme.preview.map(function(color, idx) {
                            return e('div', { style: { backgroundColor: color } });
                        })
                    ),
                    // Active Checkmark
                    isActive && e('div', { ... }, '✓')
                );
            })
        )
    )
)
```

**Wichtige Features:**

1. **Automatische Farbübernahme** - Wenn ein Theme ausgewählt wird, werden alle Farben sofort übernommen
2. **Visuelle Vorschau** - Jedes Theme zeigt seine Hauptfarben in einer Farbbar
3. **Aktiv-Indikator** - Das aktive Theme wird mit grünem Rand und Häkchen markiert
4. **Grid-Layout** - Responsive Grid mit auto-fill für optimale Darstellung

### 3. Styling

**assets/css/admin-themes.css**

Die Theme-Cards verwenden folgendes Styling:

```css
.dcb-theme-grid {
    display: grid;
    gridTemplateColumns: 'repeat(auto-fill, minmax(140px, 1fr))';
    gap: 12px;
}

.dcb-theme-card {
    padding: 12px;
    border: 2px solid #e5e7eb;
    borderRadius: 8px;
    cursor: pointer;
    transition: all 0.2s;
}

.dcb-theme-card.active {
    border-color: #10a37f;
    backgroundColor: #f0fdf9;
}

.dcb-theme-preview {
    display: flex;
    gap: 4px;
    height: 24px;
}
```

## Verfügbare Themes

1. **Standard (Hell/Dunkel)** - Die bestehenden Farben
2. **Ocean Blue** - Blau-orientiertes Theme
3. **Sunset Orange** - Orange-warmes Theme
4. **Purple Dream** - Lila-elegantes Theme
5. **Forest Green** - Grün-natürliches Theme
6. **Midnight Dark** - Dunkles Premium-Theme
7. **Rose Gold** - Rosa-goldenes Theme
8. **Corporate Blue** - Professionelles Blau
9. **Mint Fresh** - Frisches Mint-Theme
10. **High Contrast** - Barrierefreies Theme

## Datenfluss

1. **Laden:**
   - PHP lädt `OPTION_COLOR_THEME` aus der Datenbank
   - Theme-Daten werden via `wp_localize_script` an JavaScript übergeben
   - React lädt `colorTheme` aus den Settings
   - Theme-Card wird als aktiv markiert

2. **Auswählen:**
   - Benutzer klickt auf Theme-Card
   - `updateField('colorTheme', themeKey)` wird aufgerufen
   - Theme-Farben werden sofort auf Farbfelder angewendet
   - State wird aktualisiert

3. **Speichern:**
   - Benutzer klickt "Änderungen speichern"
   - POST Request zu `/dual-chatbot/v1/settings`
   - `colorTheme` wird validiert und gespeichert
   - GET Request holt frische Daten

## Validierung

Die Theme-ID wird serverseitig validiert:

```php
'colorTheme' => [Dual_Chatbot_Plugin::OPTION_COLOR_THEME, function($v) {
    $valid_themes = array_keys(dcb_get_color_themes());
    $v = is_string($v) ? sanitize_key($v) : 'default';
    return in_array($v, $valid_themes, true) ? $v : 'default';
}],
```

## Kompatibilität

- **Hell/Dunkel-Modus** bleibt erhalten (separate Option)
- **Manuelle Farbanpassung** funktioniert weiterhin
- **Theme-Farben** überschreiben Standard-Farben, können aber manuell angepasst werden

## Testing

1. Öffnen Sie den Admin-Bereich → Branding Tab
2. Wählen Sie verschiedene Themes aus
3. Überprüfen Sie die Live-Vorschau
4. Speichern Sie die Änderungen
5. Überprüfen Sie das Frontend

## Hinweise

- Das PHP-basierte Settings Field wurde entfernt (Zeile 1607 in dual-chatbot-plugin.php)
- Die Theme-Auswahl wird nur in der React-Admin-Oberfläche angezeigt
- Die Theme-CSS-Generierung erfolgt automatisch beim Laden des Frontends
