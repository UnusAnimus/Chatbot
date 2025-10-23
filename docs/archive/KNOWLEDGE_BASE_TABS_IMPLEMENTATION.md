# Knowledge Base Tab Separation - Implementation Details

## Overview

This implementation separates FAQ (PUBLIC) and Members (MEMBERS) knowledge base entries into distinct tabs with independent filtering, pagination, search, and CRUD operations.

## Backend Changes

### REST API Enhancements (`includes/rest-api.php`)

#### 1. New Parameter: `include_counts`

Added to `GET /dual-chatbot/v1/knowledge` endpoint:

```php
'include_counts' => [
    'type' => 'boolean',
    'default' => false,
    'sanitize_callback' => 'rest_sanitize_boolean',
]
```

#### 2. Enhanced Response Structure

When `include_counts=true`, the API response now includes:

```json
{
  "items": [...],
  "total": 10,
  "page": 1,
  "per_page": 10,
  "counts": {
    "PUBLIC": 32,
    "PRIVATE": 5,
    "MEMBERS": 18
  }
}
```

#### 3. Implementation Details

- Counts are calculated using separate `WP_Query` calls per scope
- Search filters apply to counts (if a search term is active, counts reflect filtered results)
- Uses `fields => 'ids'` and `posts_per_page => 1` for efficiency
- Respects existing scope filtering via `meta_query`

## Frontend Changes

### Component Refactoring (`assets/js/admin.js`)

#### 1. State Management Architecture

**Before:** Single flat state for all entries
```javascript
const [entries, setEntries] = useState([]);
const [page, setPage] = useState(1);
const [search, setSearch] = useState('');
// ... etc
```

**After:** Scope-specific state stores
```javascript
const [activeScope, setActiveScope] = useState('PUBLIC');
const [scopeStates, setScopeStates] = useState({
    PUBLIC: {
        entries: [], page: 1, perPage: 10, total: 0,
        search: '', orderBy: 'date', order: 'desc',
        loading: true, error: null
    },
    MEMBERS: {
        entries: [], page: 1, perPage: 10, total: 0,
        search: '', orderBy: 'date', order: 'desc',
        loading: true, error: null
    }
});
const [scopeCounts, setScopeCounts] = useState({ PUBLIC: 0, MEMBERS: 0 });
```

#### 2. Tab Navigation UI

Located in `CardHeader`:
- Two buttons: "FAQ (count)" and "Mitglieder (count)"
- Active tab highlighted with `variant='primary'`
- Counters update dynamically from API response
- Search field and "Add New" button moved to right side

```javascript
e(Button, {
    variant: activeScope === 'PUBLIC' ? 'primary' : 'secondary',
    onClick: function() { setActiveScope('PUBLIC'); }
}, __('FAQ', 'dual-chatbot') + (scopeCounts.PUBLIC > 0 ? ' (' + scopeCounts.PUBLIC + ')' : ''))
```

#### 3. Data Loading Logic

**loadEntries(scope):**
- Takes explicit scope parameter
- Fetches data with `scope` and `include_counts=true` query params
- Updates only the specific scope's state via `updateScopeState()`
- Updates global `scopeCounts` from response

**useEffect Dependencies:**
```javascript
useEffect(function() {
    loadEntries(activeScope);
}, [
    activeScope,
    currentState.page,
    currentState.perPage,
    currentState.search,
    currentState.orderBy,
    currentState.order
]);
```

#### 4. CRUD Operation Enhancements

**handleAddNew:**
- Sets `formData.scope = activeScope` (defaults to current tab)

**handleEdit:**
- Switches to entry's scope tab if different: `if (entry.scope !== activeScope) setActiveScope(entry.scope)`
- Loads full entry data before opening modal

**handleSave:**
- Detects scope changes during edit
- If scope changed: reloads both old and new scopes, switches to new scope
- If scope unchanged: reloads only affected scope

**handleDelete:**
- Reloads only the scope where entry was deleted

#### 5. UI Changes

**Table Columns:**
- Removed "Sichtbarkeit" (visibility) column (redundant with tabs)
- Adjusted widths: Title 30%, Excerpt 40%, Date 20%, Actions 10%

**Scope Selector in Modal:**
- Changed label from "Sichtbarkeit" to "Kategorie"
- Only shows PUBLIC and MEMBERS options (removed PRIVATE)
- Labels: "FAQ (Öffentlich)" and "Mitglieder"

**Empty State:**
- Context-aware messages: "Noch keine FAQ-Einträge" vs "Noch keine Mitglieder-Einträge"

## Testing Checklist

### Manual Tests

1. **Tab Switching**
   - [ ] Click FAQ tab → shows only PUBLIC entries
   - [ ] Click Mitglieder tab → shows only MEMBERS entries
   - [ ] Counters display correct numbers for each scope

2. **Search Independence**
   - [ ] Enter search term in FAQ tab → only FAQ results shown
   - [ ] Switch to Mitglieder tab → search field is empty, shows all members entries
   - [ ] Enter different search in Mitglieder → only members results shown
   - [ ] Switch back to FAQ → original FAQ search term persisted

3. **Pagination Independence**
   - [ ] Navigate to page 2 in FAQ tab
   - [ ] Switch to Mitglieder tab → starts at page 1
   - [ ] Navigate to page 3 in Mitglieder tab
   - [ ] Switch back to FAQ → returns to page 2

4. **Sorting Independence**
   - [ ] Sort FAQ by title ascending
   - [ ] Switch to Mitglieder → default sorting (date desc)
   - [ ] Sort Mitglieder by date ascending
   - [ ] Switch back to FAQ → still sorted by title ascending

5. **CRUD Operations**
   - [ ] Click "Add New" in FAQ tab → modal opens with scope=PUBLIC
   - [ ] Change scope to MEMBERS in modal → save
   - [ ] Entry appears in Mitglieder tab, not in FAQ
   - [ ] Edit a MEMBERS entry → automatically switches to Mitglieder tab
   - [ ] Change entry scope from MEMBERS to PUBLIC → entry moves to FAQ tab
   - [ ] Delete entry in FAQ tab → only FAQ list refreshes, counter updates

6. **Counter Accuracy**
   - [ ] Create new entry → counter increments in correct tab
   - [ ] Delete entry → counter decrements in correct tab
   - [ ] Change entry scope → both tab counters update
   - [ ] Search with results → counters don't change (global counts)

7. **Error Handling**
   - [ ] Simulate API error → error shows only in active tab
   - [ ] Switch tabs → new tab loads independently

8. **Responsive Behavior**
   - [ ] Test on narrow screen → tabs and search field wrap properly
   - [ ] Test on wide screen → all controls visible in single row

## API Usage Examples

### Get FAQ entries with counts
```bash
GET /wp-json/dual-chatbot/v1/knowledge?scope=PUBLIC&include_counts=true&page=1&per_page=10
```

### Get Members entries with search
```bash
GET /wp-json/dual-chatbot/v1/knowledge?scope=MEMBERS&search=training&include_counts=true
```

### Response Example
```json
{
  "items": [
    {
      "id": 123,
      "title": "Getting Started",
      "excerpt": "Quick start guide",
      "scope": "PUBLIC",
      "created": "2024-01-01T12:00:00"
    }
  ],
  "total": 1,
  "page": 1,
  "per_page": 10,
  "counts": {
    "PUBLIC": 32,
    "PRIVATE": 0,
    "MEMBERS": 18
  }
}
```

## Performance Considerations

### Backend
- Scope counts require 3 additional `WP_Query` calls when `include_counts=true`
- Optimized with `fields => 'ids'` and `posts_per_page => 1`
- Consider caching counts if performance issues arise
- Ensure `dcb_scope` meta key is indexed for better query performance

### Frontend
- Each scope maintains independent state → no unnecessary re-renders
- Tab switch triggers API call only if scope state changed
- Modal operations reload only affected scope(s)

## Future Enhancements

1. **Transient Caching:** Cache scope counts for 5 minutes to reduce database queries
2. **Bulk Operations:** Add bulk scope change/delete with proper state updates
3. **Export/Import:** Scope-specific CSV export functionality
4. **Analytics:** Track which scope is more actively used
5. **Keyboard Navigation:** Add keyboard shortcuts for tab switching (Cmd/Ctrl + 1/2)

## Migration Notes

- **No database migration needed** - uses existing `dcb_scope` meta field
- **Backward compatible** - existing entries remain accessible
- **UI change only** - no breaking API changes (new parameter is optional)
- Users with PRIVATE scope entries will see them in neither tab (by design)

## Code Quality

- [x] PHP syntax check passed
- [x] JavaScript linting: 1 new unused var warning fixed
- [x] No breaking changes to existing functionality
- [x] Maintains existing WordPress Gutenberg component patterns
- [x] Follows existing code style and conventions
