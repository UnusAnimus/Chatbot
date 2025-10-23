# Farbsystem-Architektur

## Übersicht

Das Dual Chatbot Plugin verwendet ein **zweischichtiges Farbsystem**:

1. **Basis-Theme** (Hell/Dunkel) - Bestimmt die UI-Grundfarben
2. **Farbthema** - Bestimmt Akzent- und Markenfarben

Dies ist die moderne, professionelle Lösung für flexible Gestaltung.

---

## Architektur

### 1. Basis-Theme (Hell/Dunkel)

**Option:** `dual_chatbot_theme` (light | dark)

**Zweck:** Bestimmt die Grundfarben für:
- Hintergrundfarben (hell/dunkel)
- Textfarben (dunkel/hell für Kontrast)
- UI-Elemente (Rahmen, Schatten, etc.)

**Anwendung:**
```javascript
// Im Frontend JavaScript verfügbar als:
DualChatbotConfig.theme // 'light' oder 'dark'
```

**CSS-Klassen:**
```css
/* Automatisch angewendet auf Chatbot-Container */
.dual-chatbot-container[data-theme="dark"] {
    --bg-base: #1a1a1a;
    --text-base: #ffffff;
}

.dual-chatbot-container[data-theme="light"] {
    --bg-base: #ffffff;
    --text-base: #000000;
}
```

---

### 2. Farbthema (Akzentfarben)

**Option:** `dual_chatbot_color_theme`

**Zweck:** Bestimmt die Marken- und Akzentfarben:
- Primärfarbe (Buttons, Links, Aktionen)
- Header-Farben (Hintergrund & Text)
- Popup-Farben (Rahmen, Body)

**Verfügbare Themes:**
1. `default` - Standard (ChatGPT-inspiriert)
2. `ocean-blue` - Beruhigendes Blau
3. `sunset-orange` - Warmes Orange
4. `purple-dream` - Kreatives Lila
5. `forest-green` - Natürliches Grün
6. `midnight-dark` - Dunkles Premium
7. `rose-gold` - Elegantes Rosa-Gold
8. `corporate-blue` - Business-Blau
9. `mint-fresh` - Frisches Mint
10. `high-contrast` - Barrierefreiheit (WCAG AAA)

**Theme-Struktur:**
```php
[
    'id' => 'ocean-blue',
    'name' => 'Ocean Blue',
    'description' => 'Beruhigendes Blau für professionelle Websites',
    'colors' => [
        'primaryColor'          => '#0ea5e9',      // Hauptfarbe
        'headerTextColor'       => '#ffffff',      // Header Text
        'popupBorderColor'      => '#bae6fd',      // Popup Rahmen
        'popupHeaderBgColor'    => '#0ea5e9',      // Popup Header BG
        'popupHeaderTextColor'  => '#ffffff',      // Popup Header Text
        'popupBodyBgColor'      => '#f0f9ff',      // Popup Body BG
    ],
    'preview' => [
        'bg'      => '#f0f9ff',   // Für Admin-Vorschau
        'accent'  => '#0ea5e9',
        'sidebar' => '#0c4a6e',
    ],
]
```

---

## Datenfluss

### Admin → Datenbank

1. **Theme-Auswahl im Admin:**
   ```javascript
   // User klickt auf Theme-Card
   onClick: function() {
       // 1. Speichere Theme-ID
       updateField('colorTheme', 'ocean-blue');
       
       // 2. Übernehme alle Farben
       setLocalData({
           ...localData,
           colorTheme: 'ocean-blue',
           primaryColor: '#0ea5e9',
           headerTextColor: '#ffffff',
           // ... alle anderen Farben
       });
   }
   ```

2. **Speichern via REST API:**
   ```javascript
   POST /wp-json/dual-chatbot/v1/settings
   {
       "colorTheme": "ocean-blue",
       "primaryColor": "#0ea5e9",
       "headerTextColor": "#ffffff",
       // ... alle Farben
   }
   ```

3. **Validierung & Speicherung:**
   ```php
   // includes/rest-api.php
   'colorTheme' => [
       Dual_Chatbot_Plugin::OPTION_COLOR_THEME, 
       function($v) {
           $valid_themes = array_keys(dcb_get_color_themes());
           return in_array($v, $valid_themes, true) ? $v : 'default';
       }
   ]
   ```

### Datenbank → Frontend

1. **PHP lädt Optionen:**
   ```php
   // dual-chatbot-plugin.php
   $theme       = get_option(self::OPTION_THEME, 'light');
   $color_theme = get_option(self::OPTION_COLOR_THEME, 'default');
   $primary     = get_option(self::OPTION_PRIMARY_COLOR, '#10a37f');
   ```

2. **CSS-Variablen werden generiert:**
   ```php
   wp_add_inline_style('dual-chatbot-style', '
       :root {
           --dual-chatbot-primary: ' . $primary . ';
           --dual-chatbot-header-text-color: ' . $header_text . ';
       }
   ');
   ```

3. **JavaScript erhält Config:**
   ```php
   wp_localize_script('dual-chatbot-script', 'DualChatbotConfig', [
       'theme' => $theme,                    // 'light' | 'dark'
       'colorTheme' => $color_theme,         // 'ocean-blue' | etc.
       'popupHeaderBgColor' => $header_bg,   // '#0ea5e9'
       // ...
   ]);
   ```

4. **Frontend anwendet Farben:**
   ```javascript
   // chatbot.js initialisiert mit
   const theme = DualChatbotConfig.theme;
   const headerBg = DualChatbotConfig.popupHeaderBgColor;
   
   // Setzt data-theme Attribut
   container.setAttribute('data-theme', theme);
   
   // Verwendet Farben
   header.style.backgroundColor = headerBg;
   ```

---

## CSS-Variablen System

### Basis-Theme Variablen (Hell/Dunkel)

```css
:root[data-theme="light"] {
    /* Hintergründe */
    --dcb-bg-primary: #ffffff;
    --dcb-bg-secondary: #f8f9fa;
    --dcb-bg-tertiary: #e9ecef;
    
    /* Texte */
    --dcb-text-primary: #000000;
    --dcb-text-secondary: #6c757d;
    --dcb-text-muted: #adb5bd;
    
    /* Rahmen */
    --dcb-border-color: #dee2e6;
    --dcb-border-light: #f1f3f5;
}

:root[data-theme="dark"] {
    /* Hintergründe */
    --dcb-bg-primary: #1a1a1a;
    --dcb-bg-secondary: #2d2d2d;
    --dcb-bg-tertiary: #3a3a3a;
    
    /* Texte */
    --dcb-text-primary: #ffffff;
    --dcb-text-secondary: #b0b0b0;
    --dcb-text-muted: #808080;
    
    /* Rahmen */
    --dcb-border-color: #404040;
    --dcb-border-light: #333333;
}
```

### Farbthema Variablen (Akzente)

```css
:root {
    /* Diese werden durch PHP dynamisch gesetzt */
    --dual-chatbot-primary: #0ea5e9;
    --dual-chatbot-header-text-color: #ffffff;
    --dual-chatbot-popup-header-bg: #0ea5e9;
    --dual-chatbot-popup-border: #bae6fd;
    --dual-chatbot-popup-body-bg: #f0f9ff;
}
```

### Verwendung im CSS

```css
.dual-chatbot-button {
    /* Akzentfarbe aus Theme */
    background-color: var(--dual-chatbot-primary);
    color: var(--dual-chatbot-header-text-color);
    
    /* Basis-Farben je nach Hell/Dunkel */
    border: 1px solid var(--dcb-border-color);
}

.dual-chatbot-message-bot {
    /* Hell/Dunkel bestimmt Hintergrund */
    background-color: var(--dcb-bg-secondary);
    color: var(--dcb-text-primary);
}

.dual-chatbot-message-user {
    /* Theme-Farbe für User-Nachrichten */
    background-color: var(--dual-chatbot-primary);
    color: var(--dual-chatbot-header-text-color);
}
```

---

## Vorteile dieser Architektur

### ✅ Trennung von Basis & Akzent
- **Basis-Theme** = UI-Struktur (Hell/Dunkel)
- **Farbthema** = Markenfarben
- Unabhängig änderbar

### ✅ Barrierefreiheit
- Automatischer Kontrast in Hell/Dunkel
- High-Contrast Theme verfügbar
- WCAG AAA konform möglich

### ✅ Flexibilität
- Jedes Farbthema funktioniert in Hell & Dunkel
- Themes können manuell angepasst werden
- Neue Themes einfach hinzufügbar

### ✅ Performance
- CSS-Variablen = Native Browser-Performance
- Keine JavaScript-Farb-Berechnungen
- Einmalige Generierung beim Laden

### ✅ Wartbarkeit
- Zentrale Theme-Definitionen in PHP
- Klare Mapping-Struktur
- Type-Safety durch PHPStan

---

## Implementierungs-Beispiele

### Theme im Frontend anwenden

```javascript
// Automatisch beim Chatbot-Init
function initChatbot() {
    const container = document.querySelector('.dual-chatbot-container');
    const theme = DualChatbotConfig.theme || 'light';
    
    // Basis-Theme setzen
    container.setAttribute('data-theme', theme);
    
    // Farbthema-Farben sind bereits via CSS-Variablen verfügbar
    // Kein JavaScript notwendig!
}
```

### Neues Theme hinzufügen

1. **Theme in `includes/themes.php` definieren:**
```php
'sunrise-yellow' => [
    'id' => 'sunrise-yellow',
    'name' => __('Sunrise Yellow', 'dual-chatbot'),
    'description' => __('Warmes Gelb für positive Energie', 'dual-chatbot'),
    'colors' => [
        'primaryColor'          => '#fbbf24',
        'headerTextColor'       => '#000000',
        'popupBorderColor'      => '#fde68a',
        'popupHeaderBgColor'    => '#fbbf24',
        'popupHeaderTextColor'  => '#000000',
        'popupBodyBgColor'      => '#fffbeb',
    ],
    'preview' => [
        'bg'      => '#fffbeb',
        'accent'  => '#fbbf24',
        'sidebar' => '#78350f',
    ],
],
```

2. **Validierung automatisch aktiv** (Theme-ID wird in `dcb_get_color_themes()` erkannt)

3. **Im Admin verfügbar** (React lädt alle Themes automatisch)

---

## Best Practices

### DO ✅
- Verwende CSS-Variablen für alle Farben
- Basis-Theme für UI, Farbthema für Marke
- Kontrastreiche Farbkombinationen
- Teste beide Modi (Hell & Dunkel)

### DON'T ❌
- Nicht Inline-Styles für Farben (außer dynamisch)
- Nicht hart-kodierte Hex-Werte im CSS
- Nicht Farbthema mit Basis-Theme vermischen
- Nicht Farben ohne Kontrast-Check

---

## Debugging

### Theme wird nicht angewendet?

1. **Prüfe Console:**
   ```javascript
   console.log('Theme:', DualChatbotConfig.theme);
   console.log('Color Theme:', DualChatbotConfig.colorTheme);
   console.log('Primary Color:', DualChatbotConfig.popupHeaderBgColor);
   ```

2. **Prüfe data-theme Attribut:**
   ```javascript
   console.log(document.querySelector('.dual-chatbot-container').dataset.theme);
   ```

3. **Prüfe CSS-Variablen:**
   ```javascript
   const styles = getComputedStyle(document.documentElement);
   console.log('Primary:', styles.getPropertyValue('--dual-chatbot-primary'));
   ```

### Farben falsch im Dunkel-Modus?

- Prüfe ob `data-theme="dark"` gesetzt ist
- Prüfe ob CSS-Regeln für `[data-theme="dark"]` existieren
- Prüfe Browser DevTools → Computed Styles

---

## Migration von alten Systemen

Wenn du von einem Single-Theme-System migrierst:

1. **Definiere Hell/Dunkel Basis-Themes**
2. **Konvertiere alte Themes zu Farbthemen**
3. **Ersetze Inline-Styles mit CSS-Variablen**
4. **Teste alle Komponenten in beiden Modi**

---

## Zusammenfassung

**Moderne Lösung = Zweischichtig:**
- Layer 1: Hell/Dunkel (Basis-UI)
- Layer 2: Farbthemen (Markenfarben)

**Umsetzung:**
- PHP: Theme-Definitionen & Validierung
- CSS: CSS-Variablen für alle Farben
- JavaScript: data-theme Attribut setzen

**Ergebnis:**
- Flexible, wartbare, performante Lösung
- Barrierefreie Farbkombinationen
- Unabhängige Änderbarkeit von Basis & Akzent
