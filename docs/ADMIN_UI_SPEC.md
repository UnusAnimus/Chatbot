# Admin UI Layout Documentation

## Dashboard Layout

```
┌────────────────────────────────────────────────────────────────────────┐
│  Dual Chatbot Dashboard                                                │
└────────────────────────────────────────────────────────────────────────┘

┌──────────────────────┬──────────────────────┬──────────────────────┐
│   Status Card        │  Connections Card    │  Quick Actions       │
│                      │                      │                      │
│ • Plugin: Enabled    │ • OpenAI: Set        │ [Zu den Settings]    │
│ • FAQ-Bot: Enabled   │ • Whisper: Set       │ [Dokumentation]      │
│ • Advisor: Disabled  │ • RAG Service: Set   │ [Test-Chat öffnen]   │
│ • Max Length: 1000   │ • RAG Endpoint: Set  │                      │
└──────────────────────┴──────────────────────┴──────────────────────┘

┌──────────────────────┬──────────────────────┬──────────────────────┐
│ Usage/Statistics     │  Knowledge Base      │  System Health       │
│                      │                      │                      │
│ Statistiken werden   │ • Dokumente: —       │ • WP: 6.8            │
│ angezeigt wenn       │ • Update: —          │ • PHP: 8.1           │
│ Analytics aktiv.     │                      │ • REST: OK           │
│                      │ [Wissensbasis]       │                      │
│ [Analytics Settings] │                      │                      │
└──────────────────────┴──────────────────────┴──────────────────────┘
```

**Responsive Behavior:**
- **Desktop (≥1200px)**: 3 columns
- **Tablet (768-1199px)**: 2 columns
- **Mobile (<768px)**: 1 column

## Settings Layout

```
┌────────────────────────────────────────────────────────────────────────┐
│  Dual Chatbot Settings                                                 │
│                                                                         │
│  [Search settings...                                               ]   │
└────────────────────────────────────────────────────────────────────────┘

┌─────────────────────┬──────────────────────────────────────────────────┐
│  Navigation         │  Content Area                                    │
│                     │                                                  │
│ ┌─────────────────┐ │ ┌──────────────────────────────────────────────┐ │
│ │ General Settings│ │ │ Site Settings                                 │ │
│ │ Branding        │ │ │                                               │ │
│ │ Integrations    │ │ │ ☐ Enable Plugin Site-Wide                    │ │
│ │ Accounts        │ │ │ ☐ Enable FAQ Bot                             │ │
│ │ Privacy         │ │ │ ☐ Enable Advisor Bot                         │ │
│ │ Knowledge       │ │ │                                               │ │
│ │ Analytics       │ │ │ Max Message Length: [1000      ]             │ │
│ │ Analytics Dash  │ │ │ Default Language:   [Deutsch ▼ ]             │ │
│ │ Developer/Tools │ │ └──────────────────────────────────────────────┘ │
│ └─────────────────┘ │                                                  │
│                     │ ┌──────────────────────────────────────────────┐ │
│                     │ │ Caching                                       │ │
│                     │ │                                               │ │
│                     │ │ ☐ Enable Query Caching                       │ │
│                     │ │ Cache TTL (seconds): [86400    ]             │ │
│                     │ └──────────────────────────────────────────────┘ │
│                     │                                                  │
└─────────────────────┴──────────────────────────────────────────────────┘
```

**Responsive Behavior:**
- **Desktop (≥1024px)**: Two-column layout with sticky sidebar
- **Tablet/Mobile (<1024px)**: Stacked layout, horizontal nav pills

## Color Scheme

### Primary Colors
- **Background**: `#fff` (White)
- **Border**: `#e5e7eb` (Light gray)
- **Text**: `#1e293b` (Dark slate)
- **Secondary Text**: `#64748b` (Medium gray)
- **Accent**: `#3b82f6` (Blue)

### Status Colors
- **Enabled/Set/OK**: `#10b981` (Green)
- **Disabled/Not Set/Error**: `#ef4444` (Red)
- **Warning**: `#fcd34d` (Yellow)

### Interactive Elements
- **Button Background**: `#f8fafc` (Light blue-gray)
- **Button Hover**: `#e2e8f0` (Darker blue-gray)
- **Primary Button**: `#3b82f6` (Blue)
- **Primary Button Hover**: `#2563eb` (Darker blue)

## Typography

### Font Sizes
- **Card Header**: 18px, weight 600
- **Section Header**: 20px, weight 600
- **Form Label**: 14px, weight 600
- **Body Text**: 14px, weight 400
- **Description**: 13px, weight 400

### Line Heights
- **Headers**: 1.2
- **Body**: 1.5
- **Descriptions**: 1.6

## Spacing System

### Margins/Padding
- **Extra Small**: 4px
- **Small**: 8px
- **Medium**: 12px
- **Regular**: 16px
- **Large**: 24px
- **Extra Large**: 32px

### Component Spacing
- **Card Padding**: 24px
- **Card Gap**: 24px
- **Form Field Gap**: 24px
- **Section Gap**: 24px

## Component Specifications

### Card Component
```css
.dcb-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05);
}

.dcb-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
}
```

### Button Component
```css
.dcb-card-button {
    padding: 10px 16px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 500;
}

.dcb-card-button-primary {
    background: #3b82f6;
    color: #fff;
}
```

### Form Input
```css
.dcb-form-input {
    padding: 10px 14px;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    font-size: 14px;
}

.dcb-form-input:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59,130,246,0.1);
}
```

## Accessibility Features

### Keyboard Navigation
- All interactive elements are keyboard accessible
- Focus states are clearly visible
- Tab order follows logical reading order

### Screen Readers
- Semantic HTML structure
- ARIA labels for icon buttons
- Descriptive link text

### Color Contrast
- All text meets WCAG AA standards (4.5:1 minimum)
- Status indicators use color + text/icons

## Browser Support

- Chrome/Edge: Latest 2 versions
- Firefox: Latest 2 versions
- Safari: Latest 2 versions
- Mobile browsers: iOS Safari 12+, Chrome Android Latest

## Performance Considerations

- CSS uses modern layout (Grid, Flexbox)
- JavaScript uses React for efficient DOM updates
- Minimal external dependencies
- Assets are minified and cached
- Responsive images (if added) use srcset
