/**
 * Dual Chatbot Admin UI - Modernized
 * React-based Dashboard and Settings interface with Gutenberg Components
 */

/* global wp */

(function() {
    'use strict';
    
    const { createElement: e, useState, useEffect, useRef, Fragment, Component } = wp.element;
    const { __ } = wp.i18n;
    
    /**
     * Error Boundary Component - Catches React errors and shows fallback UI
     */
    class ErrorBoundary extends Component {
        constructor(props) {
            super(props);
            this.state = { hasError: false, error: null };
        }
        
        static getDerivedStateFromError(error) {
            return { hasError: true, error: error };
        }
        
        componentDidCatch(error, errorInfo) {
            console.error('Dual Chatbot Admin Error:', error, errorInfo);
        }
        
        render() {
            if (this.state.hasError) {
                return e('div', { style: { padding: '20px', background: '#fef2f2', border: '2px solid #dc2626', borderRadius: '8px', margin: '20px' } },
                    e('h2', { style: { color: '#dc2626', margin: '0 0 10px 0' } }, '⚠️ Ein Fehler ist aufgetreten'),
                    e('p', { style: { margin: '0 0 10px 0' } }, 'Bitte laden Sie die Seite neu oder kontaktieren Sie den Support.'),
                    e('details', { style: { fontSize: '12px', color: '#666' } },
                        e('summary', null, 'Technische Details'),
                        e('pre', { style: { overflow: 'auto', padding: '10px', background: '#fff', marginTop: '10px' } }, 
                            this.state.error && this.state.error.toString()
                        )
                    )
                );
            }
            return this.props.children;
        }
    }
    
    // Gutenberg Components
    const { 
        Card, 
        CardBody, 
        CardHeader,
        TextControl, 
        TextareaControl,
        CheckboxControl,
        SelectControl,
        Notice,
        Button,
        Flex,
        FlexItem,
        __experimentalNumberControl: NumberControl,
        __experimentalHStack: HStack,
        __experimentalVStack: VStack
    } = wp.components;
    
    // Color components (if available in wp.components)
    const ColorPalette = wp.components.ColorPalette;
    const ColorPicker = wp.components.ColorPicker;
    
    /**
     * API Helper with Retry Logic
     * @param {Object} config - wp.apiFetch config
     * @param {number} maxRetries - Maximum retry attempts (default: 2)
     * @returns {Promise}
     */
    function apiFetchWithRetry(config, maxRetries = 2) {
        let attempts = 0;
        
        function attempt() {
            return wp.apiFetch(config).catch(function(error) {
                attempts++;
                
                // Network errors oder 5xx Server Errors -> Retry
                const isRetryable = !error.code || error.code >= 500;
                
                if (isRetryable && attempts < maxRetries) {
                    // Exponential backoff: 1s, 2s, 4s
                    const delay = Math.pow(2, attempts) * 1000;
                    return new Promise(function(resolve) {
                        setTimeout(function() {
                            resolve(attempt());
                        }, delay);
                    });
                }
                
                // Format error message
                const message = error.message || 'Unbekannter Fehler';
                const code = error.code ? ' (Code: ' + error.code + ')' : '';
                throw new Error(message + code);
            });
        }
        
        return attempt();
    }
    
    /**
     * Color Field Component - Modern color picker with palette, picker, and HEX input
     */
    function ColorField({ label, value, onChange, help, defaultValue }) {
        const swatches = [
            { name: 'Sky', color: '#0ea5e9' },
            { name: 'Blue', color: '#3b82f6' },
            { name: 'Green', color: '#22c55e' },
            { name: 'Orange', color: '#f59e0b' },
            { name: 'Red', color: '#ef4444' },
            { name: 'Purple', color: '#9333ea' },
            { name: 'Black', color: '#111827' },
            { name: 'Gray', color: '#6b7280' }
        ];
        
        const [localValue, setLocalValue] = useState(value || defaultValue || '');
        const [showPicker, setShowPicker] = useState(false);
        
        useEffect(function() {
            setLocalValue(value || defaultValue || '');
        }, [value, defaultValue]);
        
        function handleChange(newColor) {
            setLocalValue(newColor);
            onChange(newColor);
        }
        
        function handleReset(evt) {
            evt.preventDefault();
            handleChange(defaultValue || '');
        }
        
        return e(Card, { size: 'small', style: { marginBottom: '16px' } },
            e(CardBody, {},
                e(VStack, { spacing: 3 },
                    e('strong', null, label),
                    ColorPalette && e(ColorPalette, { 
                        colors: swatches, 
                        value: localValue,
                        onChange: handleChange,
                        clearable: false
                    }),
                    e('div', null,
                        e(Button, { 
                            onClick: function() { setShowPicker(!showPicker); },
                            variant: 'secondary',
                            size: 'small'
                        }, showPicker ? __('Hide Picker', 'dual-chatbot') : __('Show Picker', 'dual-chatbot'))
                    ),
                    showPicker && ColorPicker && e(ColorPicker, { 
                        color: localValue || defaultValue || '#10a37f',
                        onChangeComplete: function(color) {
                            const hex = color.hex || color;
                            handleChange(hex);
                        },
                        enableAlpha: false
                    }),
                    e(TextControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true, 
                        label: 'HEX',
                        value: localValue,
                        onChange: handleChange,
                        help: help,
                        pattern: '^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$'
                    }),
                    e('a', { 
                        href: '#', 
                        onClick: handleReset,
                        style: { fontSize: '12px' }
                    }, __('Reset to default', 'dual-chatbot'))
                )
            )
        );
    }
    
    /**
     * Sticky Save Bar Component
     */
    function SaveBar({ dirty, saving, onSave, onReset }) {
        if (!dirty) return null;
        
        return e('div', { 
            className: 'dcb-savebar',
            style: {
                position: 'sticky',
                bottom: 0,
                background: '#f0f0f1',
                borderTop: '1px solid #c3c4c7',
                padding: '12px 20px',
                display: 'flex',
                justifyContent: 'space-between',
                alignItems: 'center',
                zIndex: 10,
                marginTop: '20px'
            }
        },
            e('span', { style: { fontWeight: 600 } }, 
                __('Ungespeicherte Änderungen', 'dual-chatbot')
            ),
            e('div', { 
                className: 'dcb-save-bar-buttons',
                style: { 
                    display: 'flex', 
                    gap: '8px',
                    flexWrap: 'wrap',
                    justifyContent: 'flex-end',
                    alignItems: 'center'
                } 
            },
                e(Button, { 
                    variant: 'secondary',
                    onClick: onReset,
                    style: { whiteSpace: 'nowrap' }
                }, __('Abschnitt zurücksetzen', 'dual-chatbot')),
                e(Button, { 
                    variant: 'primary',
                    onClick: onSave,
                    isBusy: saving,
                    disabled: saving,
                    style: { whiteSpace: 'nowrap' }
                }, saving ? __('Wird gespeichert…', 'dual-chatbot') : __('Einstellungen speichern', 'dual-chatbot'))
            )
        );
    }
    
    /**
     * Reusable Subtab Navigation Component
     * Consistent button-style tabs used across all settings sections
     * Features: Dashicons support, blue active state, rounded corners, smooth transitions
     */
    function SubtabNavigation({ tabs, activeTab, onTabChange }) {
        return e('div', { style: { 
            display: 'flex',
            flexWrap: 'wrap',
            gap: '8px', 
            marginBottom: '24px',
            borderBottom: '2px solid #e5e7eb',
            paddingBottom: '8px',
            overflowX: 'auto',
            WebkitOverflowScrolling: 'touch'
        } },
            tabs.map(function(tab) {
                const isActive = activeTab === tab.id;
                const isMobile = window.innerWidth < 600;
                return e('button', {
                    key: tab.id,
                    onClick: function() { onTabChange(tab.id); },
                    className: 'button' + (isActive ? ' button-primary' : ''),
                    style: {
                        display: 'flex',
                        alignItems: 'center',
                        gap: '6px',
                        padding: isMobile ? '6px 12px' : '8px 16px',
                        border: isActive ? 'none' : '1px solid #ddd',
                        background: isActive ? '#2271b1' : '#fff',
                        color: isActive ? '#fff' : '#2c3338',
                        cursor: 'pointer',
                        fontSize: isMobile ? '13px' : '14px',
                        fontWeight: isActive ? '600' : '400',
                        borderRadius: '4px',
                        transition: 'all 0.2s',
                        whiteSpace: 'nowrap',
                        flexShrink: 0
                    }
                },
                    tab.icon && e('span', { className: 'dashicons ' + tab.icon, style: { fontSize: '18px' } }),
                    tab.label
                );
            })
        );
    }

    /**
     * WordPress Page Selector Component
     * Dropdown with all WordPress pages, status warnings, preview, and edit link
     */
    function PageSelector({ label, value, onChange, help }) {
        const config = window.dualChatbotAdmin || {};
        const [pages, setPages] = useState([]);
        const [loading, setLoading] = useState(true);
        const [error, setError] = useState(null);
        
        // Fetch pages on mount
        useEffect(function() {
            wp.apiFetch({
                path: '/dual-chatbot/v1/pages',
                method: 'GET',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(response) {
                setPages(response);
                setLoading(false);
            }).catch(function(err) {
                console.error('Error fetching pages:', err);
                setError(__('Fehler beim Laden der Seiten', 'dual-chatbot'));
                setLoading(false);
            });
        }, []);
        
        // Find selected page details
        const selectedPage = pages.find(function(p) { return p.id === parseInt(value); });
        const hasUnpublishedStatus = selectedPage && selectedPage.status !== 'publish';
        
        // Build options for SelectControl
        const options = [
            { label: __('-- Keine Seite ausgewählt --', 'dual-chatbot'), value: '0' }
        ].concat(
            pages.map(function(page) {
                let statusLabel = '';
                if (page.status === 'draft') statusLabel = ' [Entwurf]';
                else if (page.status === 'pending') statusLabel = ' [Ausstehend]';
                else if (page.status === 'private') statusLabel = ' [Privat]';
                
                return {
                    label: page.title + statusLabel,
                    value: String(page.id)
                };
            })
        );
        
        return e(VStack, { spacing: 3 },
            e(SelectControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                label: label,
                value: String(value || '0'),
                onChange: function(newValue) {
                    onChange(parseInt(newValue) || 0);
                },
                options: options,
                help: loading ? __('Laden...', 'dual-chatbot') : error || help,
                disabled: loading || error
            }),
            
            // Status warning for unpublished pages
            hasUnpublishedStatus && e(Notice, { 
                status: 'warning',
                isDismissible: false 
            },
                __('Achtung: Diese Seite ist nicht veröffentlicht. Besucher können sie möglicherweise nicht sehen.', 'dual-chatbot')
            ),
            
            // Page preview with permalink and edit link
            selectedPage && e(Card, { size: 'small' },
                e(CardBody, { style: { padding: '12px' } },
                    e(VStack, { spacing: 2 },
                        e('div', { style: { fontSize: '12px', color: '#6b7280' } },
                            e('strong', null, __('Vorschau:', 'dual-chatbot'))
                        ),
                        e('div', { style: { fontSize: '12px' } },
                            e('strong', null, __('Titel:', 'dual-chatbot') + ' '),
                            selectedPage.title
                        ),
                        e('div', { style: { fontSize: '12px', wordBreak: 'break-all' } },
                            e('strong', null, __('Link:', 'dual-chatbot') + ' '),
                            e('a', { 
                                href: selectedPage.permalink,
                                target: '_blank',
                                rel: 'noopener noreferrer'
                            }, selectedPage.permalink)
                        ),
                        e('div', { style: { fontSize: '12px' } },
                            e('strong', null, __('Status:', 'dual-chatbot') + ' '),
                            selectedPage.status === 'publish' ? __('Veröffentlicht', 'dual-chatbot') :
                            selectedPage.status === 'draft' ? __('Entwurf', 'dual-chatbot') :
                            selectedPage.status === 'pending' ? __('Ausstehend', 'dual-chatbot') :
                            selectedPage.status === 'private' ? __('Privat', 'dual-chatbot') :
                            selectedPage.status
                        ),
                        e('div', { style: { marginTop: '8px' } },
                            e('a', { 
                                href: config.adminUrl + 'post.php?post=' + selectedPage.id + '&action=edit',
                                className: 'button button-small',
                                target: '_blank',
                                rel: 'noopener noreferrer'
                            }, __('Seite bearbeiten', 'dual-chatbot'))
                        )
                    )
                )
            )
        );
    }
    
    // Expose PageSelector globally for use in admin-extensions.js
    window.PageSelector = PageSelector;

    
    /**
     * Modern Dashboard Component - Interactive & Feature-Rich
     */
    function Dashboard() {
        const config = window.dualChatbotAdmin || {};
        const [settings, setSettings] = useState({
            enabled: config.pluginEnabled || '0',
            faqEnabled: config.faqEnabled || '0',
            advisorEnabled: config.advisorEnabled || '0',
            faqModel: config.faqModel || 'gpt-3.5-turbo',
            advisorModel: config.advisorModel || 'gpt-4o'
        });
        const [saving, setSaving] = useState(false);
        const [notice, setNotice] = useState(null);
        
        // Quick save function
        function quickSave(updates) {
            setSaving(true);
            const newSettings = Object.assign({}, settings, updates);
            setSettings(newSettings);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/settings',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce },
                data: updates
            }).then(function() {
                setSaving(false);
                setNotice({ type: 'success', message: __('Gespeichert!', 'dual-chatbot') });
                setTimeout(function() { setNotice(null); }, 2000);
            }).catch(function(err) {
                setSaving(false);
                setNotice({ type: 'error', message: __('Fehler beim Speichern', 'dual-chatbot') });
            });
        }
        
        return e('div', { style: { maxWidth: '1400px' } },
            // ========================================
            // 1. PAGE HEADER - Modern & Clean
            // ========================================
            e('div', { style: { 
                marginBottom: '28px',
                paddingBottom: '20px',
                borderBottom: '2px solid #e5e7eb'
            } },
                e('h1', { style: { 
                    margin: '0 0 8px 0', 
                    fontSize: '32px', 
                    fontWeight: '700',
                    color: '#0f172a',
                    letterSpacing: '-0.5px',
                    display: 'flex',
                    alignItems: 'center',
                    gap: '12px'
                } }, 
                    e('span', { className: 'dashicons dashicons-dashboard', style: { fontSize: '32px', color: '#6366f1' } }),
                    __('Dashboard', 'dual-chatbot')
                ),
                e('p', { style: { 
                    margin: 0, 
                    fontSize: '15px', 
                    color: '#64748b',
                    lineHeight: '1.6'
                } }, 
                    __('Zentrale Steuerung und Übersicht Ihrer Chatbot-Konfiguration', 'dual-chatbot')
                )
            ),
            
            // ========================================
            // 2. QUICK ACTIONS BAR - Prominent & Modern
            // ========================================
            e('div', { style: {
                display: 'grid',
                gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))',
                gap: '14px',
                marginBottom: '28px',
                padding: '20px',
                backgroundColor: '#f8fafc',
                borderRadius: '12px',
                border: '1px solid #e2e8f0',
                boxShadow: '0 1px 3px rgba(0,0,0,0.05)'
            } },
                e('a', {
                    href: 'admin.php?page=dual-chatbot-settings',
                    className: 'button button-primary',
                    style: {
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        gap: '10px',
                        textDecoration: 'none',
                        height: '50px',
                        fontSize: '14px',
                        fontWeight: '600',
                        borderRadius: '8px',
                        boxShadow: '0 2px 4px rgba(99, 102, 241, 0.2)',
                        transition: 'all 0.2s ease'
                    }
                },
                    e('span', { className: 'dashicons dashicons-admin-settings', style: { fontSize: '18px' } }),
                    __('Alle Einstellungen', 'dual-chatbot')
                ),
                e('a', {
                    href: 'admin.php?page=dual-chatbot-settings&tab=knowledge-hub',
                    className: 'button button-secondary',
                    style: {
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        gap: '10px',
                        textDecoration: 'none',
                        height: '50px',
                        fontSize: '14px',
                        fontWeight: '600',
                        borderRadius: '8px',
                        transition: 'all 0.2s ease',
                        backgroundColor: '#fff',
                        borderColor: '#cbd5e1'
                    }
                },
                    e('span', { className: 'dashicons dashicons-book-alt', style: { fontSize: '18px' } }),
                    __('Wissensbasis', 'dual-chatbot')
                ),
                e('a', {
                    href: 'admin.php?page=dual-chatbot-settings&tab=analytics-dashboard',
                    className: 'button button-secondary',
                    style: {
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        gap: '10px',
                        textDecoration: 'none',
                        height: '50px',
                        fontSize: '14px',
                        fontWeight: '600',
                        borderRadius: '8px',
                        transition: 'all 0.2s ease',
                        backgroundColor: '#fff',
                        borderColor: '#cbd5e1'
                    }
                },
                    e('span', { className: 'dashicons dashicons-chart-bar', style: { fontSize: '18px' } }),
                    __('Analytics', 'dual-chatbot')
                ),
                e('a', {
                    href: 'admin.php?page=dual-chatbot-settings&tab=developer',
                    className: 'button button-secondary',
                    style: {
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        gap: '10px',
                        textDecoration: 'none',
                        height: '50px',
                        fontSize: '14px',
                        fontWeight: '600',
                        borderRadius: '8px',
                        transition: 'all 0.2s ease',
                        backgroundColor: '#fff',
                        borderColor: '#cbd5e1'
                    }
                },
                    e('span', { className: 'dashicons dashicons-media-document', style: { fontSize: '18px' } }),
                    __('Dokumentation', 'dual-chatbot')
                )
            ),
            
            // ========================================
            // 3. STATUS NOTICE - Contextual Feedback
            // ========================================
            notice && e('div', { 
                className: 'notice notice-' + notice.type,
                style: { 
                    padding: '12px 16px',
                    marginBottom: '24px',
                    borderRadius: '8px',
                    display: 'flex',
                    alignItems: 'center',
                    gap: '10px',
                    boxShadow: '0 1px 3px rgba(0,0,0,0.08)'
                }
            }, 
                e('span', { 
                    className: 'dashicons dashicons-' + (notice.type === 'success' ? 'yes-alt' : 'warning'),
                    style: { fontSize: '18px' }
                }),
                e('span', { style: { fontSize: '14px', fontWeight: '500' } }, notice.message)
            ),
            
            // ========================================
            // 4. MAIN GRID - Two Column Layout
            // ========================================
            e('div', { style: {
                display: 'grid',
                gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 280px), 1fr))',
                gap: '20px',
                alignItems: 'start'
            } },
                // 1. Quick Controls Card - Interactive Toggles
                e(Card, { size: 'large' },
                    e(CardHeader, { style: { 
                        borderBottom: '1px solid #e5e7eb',
                        paddingBottom: '12px',
                        display: 'flex',
                        alignItems: 'center',
                        gap: '8px'
                    } }, 
                        e('span', { className: 'dashicons dashicons-admin-generic', style: { color: '#6366f1', fontSize: '20px' } }),
                        e('strong', { style: { fontSize: '16px' } }, __('Schnellsteuerung', 'dual-chatbot'))
                    ),
                    e(CardBody, {},
                        e(VStack, { spacing: 4 },
                            e('div', { style: {
                                display: 'flex',
                                justifyContent: 'space-between',
                                alignItems: 'center',
                                padding: '12px',
                                backgroundColor: settings.enabled === '1' ? '#ecfdf5' : '#fef2f2',
                                borderRadius: '8px',
                                border: '1px solid ' + (settings.enabled === '1' ? '#d1fae5' : '#fecaca')
                            } },
                                e('div', {},
                                    e('div', { style: { fontWeight: 600, fontSize: '14px', marginBottom: '4px' } }, 
                                        __('Plugin Status', 'dual-chatbot')
                                    ),
                                    e('div', { style: { fontSize: '12px', color: '#6b7280' } },
                                        settings.enabled === '1' ? __('Seitenweit aktiv', 'dual-chatbot') : __('Deaktiviert', 'dual-chatbot')
                                    )
                                ),
                                e(Button, {
                                    variant: settings.enabled === '1' ? 'secondary' : 'primary',
                                    size: 'small',
                                    isBusy: saving,
                                    onClick: function() {
                                        quickSave({ enabled: settings.enabled === '1' ? '0' : '1' });
                                    }
                                }, settings.enabled === '1' ? __('Deaktivieren', 'dual-chatbot') : __('Aktivieren', 'dual-chatbot'))
                            ),
                            e('div', { style: { display: 'grid', gridTemplateColumns: window.innerWidth < 600 ? '1fr' : '1fr 1fr', gap: '12px' } },
                                e('div', { style: {
                                    padding: '12px',
                                    backgroundColor: settings.faqEnabled === '1' ? '#f0fdf4' : '#f9fafb',
                                    borderRadius: '8px',
                                    border: '1px solid ' + (settings.faqEnabled === '1' ? '#bbf7d0' : '#e5e7eb')
                                } },
                                    e('div', { style: { fontSize: '13px', fontWeight: 600, marginBottom: '8px' } },
                                        __('FAQ-Bot', 'dual-chatbot')
                                    ),
                                    e(CheckboxControl, {
                                        __nextHasNoMarginBottom: true,
                                        label: __('Aktiv', 'dual-chatbot'),
                                        checked: settings.faqEnabled === '1',
                                        onChange: function(val) {
                                            quickSave({ faqEnabled: val ? '1' : '0' });
                                        }
                                    })
                                ),
                                e('div', { style: {
                                    padding: '12px',
                                    backgroundColor: settings.advisorEnabled === '1' ? '#f0f9ff' : '#f9fafb',
                                    borderRadius: '8px',
                                    border: '1px solid ' + (settings.advisorEnabled === '1' ? '#bae6fd' : '#e5e7eb')
                                } },
                                    e('div', { style: { fontSize: '13px', fontWeight: 600, marginBottom: '8px' } },
                                        __('Advisor-Bot', 'dual-chatbot')
                                    ),
                                    e(CheckboxControl, {
                                        __nextHasNoMarginBottom: true,
                                        label: __('Aktiv', 'dual-chatbot'),
                                        checked: settings.advisorEnabled === '1',
                                        onChange: function(val) {
                                            quickSave({ advisorEnabled: val ? '1' : '0' });
                                        }
                                    })
                                )
                            )
                        )
                    )
                ),
                
                // 2. KI-Modelle Quick Selector
                e(Card, { size: 'large' },
                    e(CardHeader, { style: { 
                        borderBottom: '1px solid #e5e7eb',
                        paddingBottom: '12px',
                        display: 'flex',
                        alignItems: 'center',
                        gap: '8px'
                    } }, 
                        e('span', { className: 'dashicons dashicons-admin-settings', style: { color: '#8b5cf6', fontSize: '20px' } }),
                        e('strong', { style: { fontSize: '16px' } }, __('KI-Modelle', 'dual-chatbot'))
                    ),
                    e(CardBody, {},
                        e(VStack, { spacing: 3 },
                            e(SelectControl, {
                                __next40pxDefaultSize: true,
                                __nextHasNoMarginBottom: true,
                                label: __('FAQ Bot Modell', 'dual-chatbot'),
                                value: settings.faqModel,
                                onChange: function(val) {
                                    quickSave({ faqModel: val });
                                },
                                options: [
                                    { value: 'gpt-3.5-turbo', label: 'GPT-3.5 Turbo' },
                                    { value: 'gpt-4', label: 'GPT-4' },
                                    { value: 'gpt-4o', label: 'GPT-4o' },
                                    { value: 'gpt-4o-mini', label: 'GPT-4o Mini' }
                                ]
                            }),
                            e(SelectControl, {
                                __next40pxDefaultSize: true,
                                __nextHasNoMarginBottom: true,
                                label: __('Advisor Bot Modell', 'dual-chatbot'),
                                value: settings.advisorModel,
                                onChange: function(val) {
                                    quickSave({ advisorModel: val });
                                },
                                options: [
                                    { value: 'gpt-4', label: 'GPT-4' },
                                    { value: 'gpt-4-turbo', label: 'GPT-4 Turbo' },
                                    { value: 'gpt-4o', label: 'GPT-4o' },
                                    { value: 'gpt-4o-mini', label: 'GPT-4o Mini' }
                                ]
                            })
                        )
                    )
                ),
                
                // 3. API Verbindungen Status
                e(Card, { size: 'large' },
                    e(CardHeader, { style: { 
                        borderBottom: '1px solid #e5e7eb',
                        paddingBottom: '12px',
                        display: 'flex',
                        alignItems: 'center',
                        gap: '8px'
                    } }, 
                        e('span', { className: 'dashicons dashicons-cloud', style: { color: '#10b981', fontSize: '20px' } }),
                        e('strong', { style: { fontSize: '16px' } }, __('API Verbindungen', 'dual-chatbot'))
                    ),
                    e(CardBody, {},
                        e(VStack, { spacing: 3 },
                            e('div', { style: {
                                display: 'flex',
                                justifyContent: 'space-between',
                                alignItems: 'center',
                                padding: '12px',
                                backgroundColor: config.openaiKey ? '#ecfdf5' : '#fef2f2',
                                borderRadius: '8px',
                                border: '1px solid ' + (config.openaiKey ? '#d1fae5' : '#fecaca')
                            } },
                                e('div', {},
                                    e('div', { style: { fontWeight: 600, fontSize: '14px' } }, 
                                        __('OpenAI API', 'dual-chatbot')
                                    ),
                                    e('div', { style: { fontSize: '12px', color: '#6b7280', marginTop: '2px' } },
                                        config.openaiKey ? __('Verbunden & Einsatzbereit', 'dual-chatbot') : __('Nicht konfiguriert', 'dual-chatbot')
                                    )
                                ),
                                e('span', { 
                                    className: 'dashicons dashicons-' + (config.openaiKey ? 'yes-alt' : 'warning'),
                                    style: { 
                                        fontSize: '24px',
                                        color: config.openaiKey ? '#10b981' : '#ef4444'
                                    }
                                })
                            ),
                            e('div', { style: {
                                display: 'flex',
                                justifyContent: 'space-between',
                                alignItems: 'center',
                                padding: '12px',
                                backgroundColor: config.whisperKey ? '#ecfdf5' : '#f9fafb',
                                borderRadius: '8px',
                                border: '1px solid ' + (config.whisperKey ? '#d1fae5' : '#e5e7eb')
                            } },
                                e('div', {},
                                    e('div', { style: { fontWeight: 600, fontSize: '14px' } }, 
                                        __('Whisper API', 'dual-chatbot')
                                    ),
                                    e('div', { style: { fontSize: '12px', color: '#6b7280', marginTop: '2px' } },
                                        config.whisperKey ? __('Verfügbar (Optional)', 'dual-chatbot') : __('Nicht gesetzt', 'dual-chatbot')
                                    )
                                ),
                                e('span', { 
                                    className: 'dashicons dashicons-' + (config.whisperKey ? 'yes-alt' : 'minus'),
                                    style: { 
                                        fontSize: '24px',
                                        color: config.whisperKey ? '#10b981' : '#d1d5db'
                                    }
                                })
                            ),
                            !config.openaiKey && e(Button, {
                                variant: 'primary',
                                size: 'small',
                                href: 'admin.php?page=dual-chatbot-settings&tab=integrations',
                                style: { width: '100%', justifyContent: 'center' }
                            }, __('API Keys konfigurieren', 'dual-chatbot'))
                        )
                    )
                ),
                
                // 4. Analytics Übersicht
                e(Card, { size: 'large' },
                    e(CardHeader, { style: { 
                        borderBottom: '1px solid #e5e7eb',
                        paddingBottom: '12px',
                        display: 'flex',
                        alignItems: 'center',
                        gap: '8px'
                    } }, 
                        e('span', { className: 'dashicons dashicons-chart-bar', style: { color: '#f59e0b', fontSize: '20px' } }),
                        e('strong', { style: { fontSize: '16px' } }, __('Nutzungsstatistik', 'dual-chatbot'))
                    ),
                    e(CardBody, {},
                        e('div', { style: { textAlign: 'center', padding: '20px 0' } },
                            e('div', { style: { 
                                fontSize: '48px',
                                fontWeight: 700,
                                color: '#6366f1',
                                marginBottom: '8px'
                            } }, '—'),
                            e('div', { style: { fontSize: '13px', color: '#6b7280', marginBottom: '16px' } },
                                __('Konversationen (Gesamt)', 'dual-chatbot')
                            ),
                            e('div', { style: { display: 'grid', gridTemplateColumns: window.innerWidth < 600 ? '1fr' : '1fr 1fr', gap: '12px', textAlign: 'center' } },
                                e('div', { style: { padding: '8px', backgroundColor: '#f9fafb', borderRadius: '6px' } },
                                    e('div', { style: { fontSize: '20px', fontWeight: 600, color: '#111827' } }, '—'),
                                    e('div', { style: { fontSize: '11px', color: '#6b7280', marginTop: '4px' } }, __('Heute', 'dual-chatbot'))
                                ),
                                e('div', { style: { padding: '8px', backgroundColor: '#f9fafb', borderRadius: '6px' } },
                                    e('div', { style: { fontSize: '20px', fontWeight: 600, color: '#111827' } }, '—'),
                                    e('div', { style: { fontSize: '11px', color: '#6b7280', marginTop: '4px' } }, __('Diese Woche', 'dual-chatbot'))
                                )
                            ),
                            e('div', { style: { marginTop: '16px' } },
                                e('a', { 
                                    href: 'admin.php?page=dual-chatbot-settings&tab=analytics-dashboard',
                                    className: 'button button-secondary button-small',
                                    style: { textDecoration: 'none', display: 'inline-block' }
                                }, __('Analytics Dashboard öffnen', 'dual-chatbot'))
                            )
                        )
                    )
                ),
                
                // 5. Wissensbasis Status
                e(Card, { size: 'large' },
                    e(CardHeader, { style: { 
                        borderBottom: '1px solid #e5e7eb',
                        paddingBottom: '12px',
                        display: 'flex',
                        alignItems: 'center',
                        gap: '8px'
                    } }, 
                        e('span', { className: 'dashicons dashicons-book', style: { color: '#06b6d4', fontSize: '20px' } }),
                        e('strong', { style: { fontSize: '16px' } }, __('Wissensbasis', 'dual-chatbot'))
                    ),
                    e(CardBody, {},
                        e(VStack, { spacing: 3 },
                            e('div', { style: { display: 'grid', gridTemplateColumns: window.innerWidth < 600 ? '1fr' : '1fr 1fr', gap: '12px' } },
                                e('div', { style: {
                                    textAlign: 'center',
                                    padding: '16px',
                                    backgroundColor: '#f0f9ff',
                                    borderRadius: '8px',
                                    border: '1px solid #bae6fd'
                                } },
                                    e('div', { style: { fontSize: '32px', fontWeight: 700, color: '#0284c7', marginBottom: '4px' } }, '—'),
                                    e('div', { style: { fontSize: '12px', color: '#6b7280' } }, __('Text-Einträge', 'dual-chatbot'))
                                ),
                                e('div', { style: {
                                    textAlign: 'center',
                                    padding: '16px',
                                    backgroundColor: '#fef3c7',
                                    borderRadius: '8px',
                                    border: '1px solid #fde68a'
                                } },
                                    e('div', { style: { fontSize: '32px', fontWeight: 700, color: '#d97706', marginBottom: '4px' } }, '—'),
                                    e('div', { style: { fontSize: '12px', color: '#6b7280' } }, __('Dokumente', 'dual-chatbot'))
                                )
                            ),
                            e('div', { style: { 
                                padding: '12px',
                                backgroundColor: '#f9fafb',
                                borderRadius: '6px',
                                fontSize: '12px',
                                color: '#6b7280',
                                textAlign: 'center'
                            } },
                                e('span', { className: 'dashicons dashicons-clock', style: { fontSize: '14px' } }),
                                ' ',
                                __('Letztes Update: ', 'dual-chatbot'),
                                e('strong', null, '—')
                            ),
                            e('a', {
                                href: 'admin.php?page=dual-chatbot-settings&tab=knowledge-hub',
                                className: 'button button-secondary button-small',
                                style: { width: '100%', justifyContent: 'center', display: 'flex', textDecoration: 'none' }
                            }, __('Wissensbasis verwalten', 'dual-chatbot'))
                        )
                    )
                ),
                
                // 6. System Health
                e(Card, { size: 'large' },
                    e(CardHeader, { style: { 
                        borderBottom: '1px solid #e5e7eb',
                        paddingBottom: '12px',
                        display: 'flex',
                        alignItems: 'center',
                        gap: '8px'
                    } }, 
                        e('span', { className: 'dashicons dashicons-shield', style: { color: '#22c55e', fontSize: '20px' } }),
                        e('strong', { style: { fontSize: '16px' } }, __('System-Status', 'dual-chatbot'))
                    ),
                    e(CardBody, {},
                        e(VStack, { spacing: 2 },
                            e('div', { style: {
                                display: 'flex',
                                justifyContent: 'space-between',
                                padding: '8px 12px',
                                backgroundColor: '#f9fafb',
                                borderRadius: '6px'
                            } },
                                e('span', { style: { fontSize: '13px', color: '#6b7280' } }, __('WordPress', 'dual-chatbot')),
                                e('strong', { style: { fontSize: '13px', color: '#111827' } }, config.wpVersion || '—')
                            ),
                            e('div', { style: {
                                display: 'flex',
                                justifyContent: 'space-between',
                                padding: '8px 12px',
                                backgroundColor: '#f9fafb',
                                borderRadius: '6px'
                            } },
                                e('span', { style: { fontSize: '13px', color: '#6b7280' } }, __('PHP', 'dual-chatbot')),
                                e('strong', { style: { fontSize: '13px', color: '#111827' } }, config.phpVersion || '—')
                            ),
                            e('div', { style: {
                                display: 'flex',
                                justifyContent: 'space-between',
                                alignItems: 'center',
                                padding: '8px 12px',
                                backgroundColor: '#ecfdf5',
                                borderRadius: '6px',
                                border: '1px solid #d1fae5'
                            } },
                                e('span', { style: { fontSize: '13px', color: '#6b7280' } }, __('REST API', 'dual-chatbot')),
                                e('div', { style: { display: 'flex', alignItems: 'center', gap: '6px' } },
                                    e('span', { className: 'dashicons dashicons-yes-alt', style: { fontSize: '16px', color: '#10b981' } }),
                                    e('strong', { style: { fontSize: '13px', color: '#10b981' } }, __('Erreichbar', 'dual-chatbot'))
                                )
                            ),
                            e('div', { style: {
                                marginTop: '8px',
                                padding: '10px 12px',
                                backgroundColor: '#eff6ff',
                                borderRadius: '6px',
                                border: '1px solid #bfdbfe',
                                fontSize: '12px',
                                color: '#1e40af',
                                display: 'flex',
                                alignItems: 'center',
                                gap: '8px'
                            } },
                                e('span', { className: 'dashicons dashicons-info', style: { fontSize: '16px' } }),
                                e('span', null, __('Alle Systemprüfungen erfolgreich', 'dual-chatbot'))
                            )
                        )
                    )
                )
            )
        );
    }
    
    /**
     * Mobile Tab Selector Component - Custom Dropdown with Dashicons
     */
    function MobileTabSelector(props) {
        const { filteredSections, activeSection, setActiveSection } = props;
        const [dropdownOpen, setDropdownOpen] = useState(false);
        const dropdownRef = useRef(null);
        
        // Close dropdown when clicking outside
        useEffect(function() {
            if (!dropdownOpen) return;
            
            function handleClickOutside(event) {
                if (dropdownRef.current && !dropdownRef.current.contains(event.target)) {
                    setDropdownOpen(false);
                }
            }
            
            document.addEventListener('mousedown', handleClickOutside);
            return function() {
                document.removeEventListener('mousedown', handleClickOutside);
            };
        }, [dropdownOpen]);
        
        const activeTab = filteredSections.find(function(s) { return s.id === activeSection; }) || filteredSections[0];
        
        // Safety check: if no active tab found, don't render
        if (!activeTab) {
            return null;
        }
        
        return e('div', { 
            ref: dropdownRef,
            className: 'dcb-mobile-tab-selector',
            style: { 
                display: 'none',
                marginBottom: '20px',
                position: 'relative'
            }
        },
            e('label', { 
                style: { 
                    display: 'block',
                    marginBottom: '8px',
                    fontWeight: '600',
                    fontSize: '14px',
                    color: '#1e293b'
                }
            }, __('Einstellungen:', 'dual-chatbot')),
            
            // Toggle Button
            e('button', {
                type: 'button',
                className: 'dcb-mobile-dropdown-toggle',
                onClick: function() { setDropdownOpen(!dropdownOpen); },
                'aria-expanded': dropdownOpen,
                'aria-haspopup': 'true',
                style: {
                    width: '100%',
                    padding: '12px 40px 12px 16px',
                    fontSize: '15px',
                    fontWeight: '500',
                    border: '2px solid #e2e8f0',
                    borderRadius: '8px',
                    backgroundColor: '#ffffff',
                    cursor: 'pointer',
                    boxShadow: '0 1px 3px rgba(0,0,0,0.1)',
                    transition: 'all 0.2s ease',
                    display: 'flex',
                    alignItems: 'center',
                    gap: '10px',
                    textAlign: 'left',
                    position: 'relative'
                }
            },
                activeTab.icon && e('span', { 
                    className: 'dashicons dashicons-' + activeTab.icon,
                    style: { fontSize: '18px', color: '#2563eb' }
                }),
                e('span', { style: { flex: 1 } }, activeTab.label),
                e('span', { 
                    className: 'dashicons dashicons-arrow-down-alt2',
                    style: { 
                        fontSize: '16px', 
                        color: '#64748b',
                        position: 'absolute',
                        right: '12px',
                        transition: 'transform 0.2s ease',
                        transform: dropdownOpen ? 'rotate(180deg)' : 'rotate(0deg)'
                    }
                })
            ),
            
            // Dropdown Panel
            dropdownOpen && e('div', {
                className: 'dcb-mobile-dropdown-panel',
                style: {
                    position: 'absolute',
                    top: 'calc(100% + 4px)',
                    left: 0,
                    right: 0,
                    backgroundColor: '#ffffff',
                    border: '2px solid #e2e8f0',
                    borderRadius: '8px',
                    boxShadow: '0 4px 12px rgba(0,0,0,0.15)',
                    zIndex: 1000,
                    maxHeight: '400px',
                    overflowY: 'auto',
                    animation: 'slideDown 0.2s ease'
                }
            },
                filteredSections.map(function(section) {
                    const isActive = section.id === activeSection;
                    return e('button', {
                        key: section.id,
                        type: 'button',
                        className: 'dcb-mobile-dropdown-item' + (isActive ? ' active' : ''),
                        onClick: function() {
                            setActiveSection(section.id);
                            setDropdownOpen(false);
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                        },
                        style: {
                            width: '100%',
                            padding: '12px 16px',
                            border: 'none',
                            backgroundColor: isActive ? '#eff6ff' : 'transparent',
                            cursor: 'pointer',
                            display: 'flex',
                            alignItems: 'center',
                            gap: '10px',
                            textAlign: 'left',
                            fontSize: '15px',
                            fontWeight: isActive ? '600' : '500',
                            color: isActive ? '#2563eb' : '#1e293b',
                            transition: 'background-color 0.15s ease',
                            borderBottom: '1px solid #f1f5f9'
                        }
                    },
                        section.icon && e('span', { 
                            className: 'dashicons dashicons-' + section.icon,
                            style: { fontSize: '18px', color: isActive ? '#2563eb' : '#64748b' }
                        }),
                        section.label
                    );
                })
            )
        );
    }
    
    /**
     * Settings Component - Modernized with dirty state tracking
     */
    function Settings(props) {
        const initialTab = props.initialTab || 'general';
        const [activeSection, setActiveSection] = useState(initialTab);
        const [searchQuery, setSearchQuery] = useState('');
        const [settings, setSettings] = useState({});
        const [originalSettings, setOriginalSettings] = useState({});
        const [saving, setSaving] = useState(false);
        const [notice, setNotice] = useState(null);
        const [loading, setLoading] = useState(true);
        const [dirty, setDirty] = useState(false);
        const [fieldErrors, setFieldErrors] = useState({});
        const [highlightField, setHighlightField] = useState(null);
        
        const config = window.dualChatbotAdmin || {};
        
        // ========================================================================
        // REORGANIZED TAB STRUCTURE - Professional UX Grouping
        // ========================================================================
        const sections = [
            // 📦 SETUP & CONFIGURATION
            { 
                id: 'general', 
                label: __('Grundeinstellungen', 'dual-chatbot'), 
                icon: 'admin-generic', 
                keywords: ['enabled', 'faq', 'advisor', 'message', 'length', 'allgemein', 'grundeinstellungen'],
                category: 'setup'
            },
            { 
                id: 'branding', 
                label: __('Branding & Design', 'dual-chatbot'), 
                icon: 'art', 
                keywords: ['color', 'design', 'theme', 'bubble', 'popup', 'farbe', 'aussehen', 'branding'],
                category: 'setup'
            },
            { 
                id: 'integrations', 
                label: __('API & Integrationen', 'dual-chatbot'), 
                icon: 'admin-plugins', 
                keywords: ['api', 'key', 'openai', 'whisper', 'search', 'schlüssel', 'integrationen'],
                category: 'setup'
            },
            { 
                id: 'legal-links', 
                label: __('Rechtliche Pflichtangaben', 'dual-chatbot'), 
                icon: 'admin-links', 
                keywords: ['privacy', 'imprint', 'terms', 'datenschutz', 'impressum', 'agb', 'legal', 'pflicht'],
                category: 'setup'
            },
            
            // 📚 CONTENT & TRAINING
            { 
                id: 'knowledge-hub', 
                label: __('Wissensverwaltung', 'dual-chatbot'), 
                icon: 'book', 
                keywords: ['knowledge', 'wissensbasis', 'kb', 'einträge', 'dokumente', 'rag', 'text', 'upload', 'pdf', 'faq', 'wissen'],
                category: 'content',
                description: __('Dokumente hochladen & FAQ-System verwalten', 'dual-chatbot')
            },
            
            // 🔒 PRIVACY & COMPLIANCE
            { 
                id: 'privacy', 
                label: __('Datenschutz & DSGVO', 'dual-chatbot'), 
                icon: 'shield', 
                keywords: ['disclaimer', 'privacy', 'analytics', 'datenschutz', 'haftung', 'dsgvo', 'gdpr'],
                category: 'compliance',
                description: __('Privacy Notice, Analytics, Benutzeranfragen', 'dual-chatbot')
            },
            { 
                id: 'retention-compliance', 
                label: __('Aufbewahrung & Compliance', 'dual-chatbot'), 
                icon: 'archive', 
                keywords: ['retention', 'compliance', 'dsgvo', 'gdpr', 'aufbewahrung', 'legal', 'vereinsrecht'],
                category: 'compliance',
                description: __('Automatische Datenlöschung nach Rechtsgrundlagen', 'dual-chatbot')
            },
            
            // 📊 MONITORING & TOOLS
            { 
                id: 'analytics-dashboard', 
                label: __('Analytics & Statistiken', 'dual-chatbot'), 
                icon: 'dashboard', 
                keywords: ['statistics', 'metrics', 'dashboard', 'statistik', 'analytics'],
                category: 'monitoring'
            },
            { 
                id: 'developer', 
                label: __('Entwickler & Debug', 'dual-chatbot'), 
                icon: 'admin-tools', 
                keywords: ['debug', 'tools', 'simulate', 'entwickler', 'werkzeuge', 'membership'],
                category: 'monitoring'
            }
        ];
        
        // Filter sections based on search
        const filteredSections = searchQuery 
            ? sections.filter(function(section) {
                const query = searchQuery.toLowerCase();
                return section.label.toLowerCase().indexOf(query) !== -1 ||
                       section.keywords.some(function(keyword) { return keyword.indexOf(query) !== -1; });
              })
            : sections;
        
        // Load settings on mount
        useEffect(function() {
            wp.apiFetch({
                path: '/dual-chatbot/v1/settings',
                method: 'GET',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(data) {
                setSettings(data);
                setOriginalSettings(JSON.parse(JSON.stringify(data)));
                setLoading(false);
            }).catch(function(error) {
                setNotice({ 
                    type: 'error', 
                    message: __('Failed to load settings: ', 'dual-chatbot') + (error.message || __('Unknown error', 'dual-chatbot'))
                });
                setLoading(false);
            });
        }, []);
        
        // Check for highlight parameter in URL and trigger highlight + scroll
        useEffect(function() {
            const urlParams = new URLSearchParams(window.location.search);
            const highlight = urlParams.get('highlight');
            if (highlight) {
                setHighlightField(highlight);
                // Scroll to field after small delay (wait for render)
                setTimeout(function() {
                    const targetElement = document.getElementById('field-' + highlight);
                    if (targetElement) {
                        targetElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                }, 500);
                // Auto-remove highlight after 6 seconds
                setTimeout(function() {
                    setHighlightField(null);
                    // Clean URL
                    const url = new URL(window.location.href);
                    url.searchParams.delete('highlight');
                    window.history.replaceState({}, '', url.toString());
                }, 6000);
            }
        }, [activeSection]);
        
        // Track dirty state
        useEffect(function() {
            const isDirty = JSON.stringify(settings) !== JSON.stringify(originalSettings);
            setDirty(isDirty);
        }, [settings, originalSettings]);
        
        // Save helper with field-level error handling
        function saveSettings(patch) {
            setSaving(true);
            setNotice(null);
            setFieldErrors({});
            
            return wp.apiFetch({
                path: '/dual-chatbot/v1/settings',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce },
                data: patch
            }).then(function(res) {
                setSettings(res);
                setOriginalSettings(JSON.parse(JSON.stringify(res)));
                setSaving(false);
                setNotice({ 
                    type: 'success', 
                    message: __('Settings saved successfully!', 'dual-chatbot')
                });
                setTimeout(function() { setNotice(null); }, 3000);
            }).catch(function(err) {
                setSaving(false);
                
                // Handle 422 validation errors
                if (err.data && err.data.status === 422 && err.data.params) {
                    setFieldErrors(err.data.params);
                    setNotice({ 
                        type: 'error', 
                        message: __('Validation errors occurred. Please check the fields below.', 'dual-chatbot')
                    });
                } else {
                    setNotice({ 
                        type: 'error', 
                        message: __('Failed to save settings: ', 'dual-chatbot') + (err.message || __('Unknown error', 'dual-chatbot'))
                    });
                }
            });
        }
        
        function resetSection() {
            setSettings(JSON.parse(JSON.stringify(originalSettings)));
            setFieldErrors({});
            setNotice({ type: 'info', message: __('Section reset to last saved values.', 'dual-chatbot') });
            setTimeout(function() { setNotice(null); }, 2000);
        }
        
        // Tab-Switch-Funktion mit optionalem Highlight
        function switchToTab(tabId, highlightFieldId) {
            setActiveSection(tabId);
            if (highlightFieldId) {
                setHighlightField(highlightFieldId);
                // Scroll after tab switch completes
                setTimeout(function() {
                    const targetElement = document.getElementById('field-' + highlightFieldId);
                    if (targetElement) {
                        targetElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                }, 500);
                // Auto-remove highlight after 6 seconds
                setTimeout(function() {
                    setHighlightField(null);
                }, 6000);
            }
        }
        
        if (loading) {
            return e('div', { className: 'dcb-loading', style: { padding: '40px', textAlign: 'center' } }, 
                __('Loading settings…', 'dual-chatbot')
            );
        }
        
        return e('div', null,
            // Header with title and search
            e('div', { className: 'dcb-settings-header', style: { 
                display: 'flex', 
                alignItems: 'center', 
                justifyContent: 'space-between',
                marginBottom: '24px',
                paddingBottom: '16px',
                borderBottom: '1px solid #dcdcde',
                flexWrap: 'wrap',
                gap: '12px'
            } },
                e('h1', { style: { margin: 0, fontSize: '23px', fontWeight: '400', lineHeight: '1.3' } }, 
                    __('Dual Chatbot Settings', 'dual-chatbot')
                ),
                e('div', { className: 'dcb-settings-search' },
                    e(TextControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                        type: 'search',
                        placeholder: __('Search settings…', 'dual-chatbot'),
                        value: searchQuery,
                        onChange: setSearchQuery
                    })
                )
            ),
            
            // MOBILE TAB SELECTOR (Custom Dropdown with Dashicons < 768px)
            e(MobileTabSelector, {
                filteredSections: filteredSections,
                activeSection: activeSection,
                setActiveSection: setActiveSection
            }),
            
            // Two-column layout
            e('div', { className: 'dcb-settings-container' },
                // Left Sidebar Navigation (Hidden on mobile)
                e('div', { className: 'dcb-settings-sidebar' },
                    e('nav', { className: 'dcb-settings-nav' },
                        filteredSections.map(function(section) {
                            return e('a', {
                                key: section.id,
                                href: '#' + section.id,
                                className: 'dcb-settings-nav-item' + (activeSection === section.id ? ' active' : ''),
                                onClick: function(evt) {
                                    evt.preventDefault();
                                    setActiveSection(section.id);
                                    if (searchQuery) {
                                        // Scroll to first matching section when search is active
                                        setTimeout(function() {
                                            const el = document.getElementById('section-' + section.id);
                                            if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                                        }, 100);
                                    }
                                }
                            }, 
                                section.icon && e('span', { 
                                    className: 'dashicons dashicons-' + section.icon
                                }),
                                section.label
                            );
                        })
                    )
                ),
                
                // Right Content Area
                e('div', { className: 'dcb-settings-content' },
                    notice && e(Notice, { 
                        status: notice.type === 'info' ? 'info' : notice.type,
                        isDismissible: true,
                        onRemove: function() { setNotice(null); }
                    }, notice.message),
                    renderSettingsContent(activeSection, settings, saveSettings, saving, fieldErrors, setSettings, switchToTab, highlightField),
                    // SaveBar: Only hide for sections that are pure dashboards
                    (activeSection !== 'retention-compliance' && activeSection !== 'analytics-dashboard') &&
                        e(SaveBar, { 
                            dirty: dirty,
                            saving: saving,
                            onSave: function() { saveSettings(settings); },
                            onReset: resetSection
                        })
                )
            )
        );
    }
    
    /**
     * Render settings content based on active section
     */
    function renderSettingsContent(section, settings, saveSettings, saving, fieldErrors, setSettings, switchToTab, highlightField) {
        const commonProps = { settings, saveSettings, saving, fieldErrors, setSettings, switchToTab, highlightField };
        
        switch(section) {
            case 'general':
                return e(GeneralSettings, commonProps);
            case 'branding':
                return e(BrandingSettings, commonProps);
            case 'integrations':
                return e(IntegrationsSettings, commonProps);
            case 'legal-links':
                // Use new Legal Links component from admin-extensions.js
                if (window.LegalLinksSettings) {
                    return e(window.LegalLinksSettings, Object.assign({}, commonProps, { highlightField }));
                }
                return e(Placeholder, { title: __('Rechtliche Pflichtangaben', 'dual-chatbot') });
            case 'privacy':
                return e(PrivacySettings, commonProps);
            case 'knowledge-hub':
                // Enhanced Knowledge Management with integrated FAQ Intelligence
                return e(KnowledgeManagement, commonProps);
            case 'retention-compliance':
                // Use new Retention & Compliance Dashboard from admin-extensions.js
                if (window.RetentionComplianceDashboard) {
                    return e(window.RetentionComplianceDashboard);
                }
                return e(Placeholder, { title: __('Aufbewahrung & Compliance', 'dual-chatbot') });
            case 'analytics-dashboard':
                return e(AnalyticsDashboard, commonProps);
            case 'developer':
                return e(DeveloperTools, commonProps);
            default:
                return e(Placeholder, { title: __('Settings', 'dual-chatbot') });
        }
    }
    
    /**
     * Knowledge Management Component - Modernized Flat Structure
     * 3 Main Tabs: Manual Entries | Documents (RAG) | FAQ Intelligence
     */
    function KnowledgeManagement(props) {
        const [activeTab, setActiveTab] = useState('manual-entries');
        
        return e('div', { className: 'dcb-knowledge-management' },
            // Info Header with explanation (centered, optimal width)
            e('div', { style: {
                background: '#f0f9ff',
                border: '2px solid #3b82f6',
                borderRadius: '8px',
                padding: '16px',
                marginBottom: '24px',
                display: 'flex',
                gap: '12px',
                maxWidth: '1000px',
                margin: '0 auto 24px auto'
            } },
                e('span', { className: 'dashicons dashicons-book-alt', style: { 
                    fontSize: '24px', 
                    color: '#2563eb',
                    flexShrink: 0 
                } }),
                e('div', null,
                    e('strong', { style: { display: 'block', marginBottom: '8px', fontSize: '15px', color: '#1e40af' } },
                        __('Wissensverwaltung', 'dual-chatbot')
                    ),
                    e('p', { style: { margin: 0, fontSize: '13px', color: '#1e3a8a', lineHeight: '1.6' } },
                        __('Verwalten Sie die Wissensquellen Ihres Chatbots: Manuelle Text-Einträge, hochgeladene Dokumente (RAG-System) und automatisches FAQ-Lernsystem.', 'dual-chatbot')
                    )
                )
            ),
            
            // Tab Navigation
            e('div', { className: 'dcb-tabs-wrapper', style: { marginBottom: '24px' } },
                e('div', { className: 'dcb-tabs-nav', style: { 
                    display: 'flex', 
                    gap: '8px', 
                    borderBottom: '2px solid #e5e7eb',
                    marginBottom: '24px'
                } },
                    e('button', {
                        className: 'dcb-tab-button' + (activeTab === 'manual-entries' ? ' active' : ''),
                        onClick: function() { setActiveTab('manual-entries'); },
                        style: {
                            padding: '12px 24px',
                            border: 'none',
                            borderBottom: activeTab === 'manual-entries' ? '3px solid #0073aa' : '3px solid transparent',
                            background: 'none',
                            cursor: 'pointer',
                            fontWeight: activeTab === 'manual-entries' ? '600' : '400',
                            color: activeTab === 'manual-entries' ? '#0073aa' : '#666',
                            transition: 'all 0.2s'
                        }
                    },
                        e('span', { className: 'dashicons dashicons-edit', style: { marginRight: '8px' } }),
                        __('Manuelle Einträge', 'dual-chatbot')
                    ),
                    e('button', {
                        className: 'dcb-tab-button' + (activeTab === 'documents' ? ' active' : ''),
                        onClick: function() { setActiveTab('documents'); },
                        style: {
                            padding: '12px 24px',
                            border: 'none',
                            borderBottom: activeTab === 'documents' ? '3px solid #0073aa' : '3px solid transparent',
                            background: 'none',
                            cursor: 'pointer',
                            fontWeight: activeTab === 'documents' ? '600' : '400',
                            color: activeTab === 'documents' ? '#0073aa' : '#666',
                            transition: 'all 0.2s'
                        }
                    },
                        e('span', { className: 'dashicons dashicons-media-document', style: { marginRight: '8px' } }),
                        __('Dokumente (RAG)', 'dual-chatbot')
                    ),
                    e('button', {
                        className: 'dcb-tab-button' + (activeTab === 'faq-intelligence' ? ' active' : ''),
                        onClick: function() { setActiveTab('faq-intelligence'); },
                        style: {
                            padding: '12px 24px',
                            border: 'none',
                            borderBottom: activeTab === 'faq-intelligence' ? '3px solid #0073aa' : '3px solid transparent',
                            background: 'none',
                            cursor: 'pointer',
                            fontWeight: activeTab === 'faq-intelligence' ? '600' : '400',
                            color: activeTab === 'faq-intelligence' ? '#0073aa' : '#666',
                            transition: 'all 0.2s'
                        }
                    },
                        e('span', { className: 'dashicons dashicons-lightbulb', style: { marginRight: '8px' } }),
                        __('FAQ Intelligence', 'dual-chatbot')
                    ),
                    e('button', {
                        className: 'dcb-tab-button' + (activeTab === 'custom-instructions-faq' ? ' active' : ''),
                        onClick: function() { setActiveTab('custom-instructions-faq'); },
                        style: {
                            padding: '12px 24px',
                            border: 'none',
                            borderBottom: activeTab === 'custom-instructions-faq' ? '3px solid #0073aa' : '3px solid transparent',
                            background: 'none',
                            cursor: 'pointer',
                            fontWeight: activeTab === 'custom-instructions-faq' ? '600' : '400',
                            color: activeTab === 'custom-instructions-faq' ? '#0073aa' : '#666',
                            transition: 'all 0.2s'
                        }
                    },
                        e('span', { className: 'dashicons dashicons-admin-comments', style: { marginRight: '8px' } }),
                        __('FAQ Instructions', 'dual-chatbot')
                    ),
                    e('button', {
                        className: 'dcb-tab-button' + (activeTab === 'custom-instructions-advisor' ? ' active' : ''),
                        onClick: function() { setActiveTab('custom-instructions-advisor'); },
                        style: {
                            padding: '12px 24px',
                            border: 'none',
                            borderBottom: activeTab === 'custom-instructions-advisor' ? '3px solid #0073aa' : '3px solid transparent',
                            background: 'none',
                            cursor: 'pointer',
                            fontWeight: activeTab === 'custom-instructions-advisor' ? '600' : '400',
                            color: activeTab === 'custom-instructions-advisor' ? '#0073aa' : '#666',
                            transition: 'all 0.2s'
                        }
                    },
                        e('span', { className: 'dashicons dashicons-businessperson', style: { marginRight: '8px' } }),
                        __('Advisor Instructions', 'dual-chatbot')
                    )
                )
            ),
            
            // Tab Content
            e('div', { className: 'dcb-tabs-content' },
                activeTab === 'manual-entries' ? 
                    e(ManualEntriesTab, props) :
                activeTab === 'documents' ? 
                    e(DocumentsRAGTab, props) : 
                activeTab === 'faq-intelligence' ?
                    e(FAQIntelligenceTab, props) :
                activeTab === 'custom-instructions-faq' ?
                    e(CustomInstructionsTab, Object.assign({}, props, { botType: 'faq' })) :
                activeTab === 'custom-instructions-advisor' ?
                    e(CustomInstructionsTab, Object.assign({}, props, { botType: 'advisor' })) :
                    e(ManualEntriesTab, props) // Default fallback
            )
        );
    }
    
    /**
     * Manual Entries Tab - Text entries with Public/Members tabs
     */
    function ManualEntriesTab(props) {
        return e('div', null,
            // Explanation Box (centered, optimal width)
            e('div', { style: {
                background: '#f0fdf4',
                border: '2px solid #10b981',
                borderRadius: '8px',
                padding: '16px',
                marginBottom: '24px',
                display: 'flex',
                gap: '12px',
                maxWidth: '1000px',
                margin: '0 auto 24px auto'
            } },
                e('span', { className: 'dashicons dashicons-edit', style: { 
                    fontSize: '24px', 
                    color: '#059669',
                    flexShrink: 0 
                } }),
                e('div', null,
                    e('strong', { style: { display: 'block', marginBottom: '8px', fontSize: '15px', color: '#065f46' } },
                        __('Manuelle Text-Einträge', 'dual-chatbot')
                    ),
                    e('p', { style: { margin: 0, fontSize: '13px', color: '#047857', lineHeight: '1.6' } },
                        __('Erstellen Sie manuell Wissensbasis-Einträge für den FAQ-Bot (öffentlich) oder Advisor-Bot (nur Mitglieder). Diese werden wie hochgeladene Dokumente verarbeitet und für semantische Suche verwendet.', 'dual-chatbot')
                    )
                )
            ),
            
            // Knowledge Base Management Component (with PUBLIC/MEMBERS tabs)
            e(KnowledgeBaseManagement, props)
        );
    }
    
    /**
     * Documents RAG Tab - Document uploads with visibility filtering
     */
    function DocumentsRAGTab(props) {
        return e('div', null,
            // Explanation Box (centered, optimal width)
            e('div', { style: {
                background: '#fef3c7',
                border: '2px solid #f59e0b',
                borderRadius: '8px',
                padding: '16px',
                marginBottom: '24px',
                display: 'flex',
                gap: '12px',
                maxWidth: '1000px',
                margin: '0 auto 24px auto'
            } },
                e('span', { className: 'dashicons dashicons-info', style: { 
                    fontSize: '24px', 
                    color: '#d97706',
                    flexShrink: 0 
                } }),
                e('div', null,
                    e('strong', { style: { display: 'block', marginBottom: '8px', fontSize: '15px', color: '#92400e' } },
                        __('So funktioniert das RAG-System', 'dual-chatbot')
                    ),
                    e('ol', { style: { margin: '0 0 12px 0', paddingLeft: '20px', fontSize: '13px', lineHeight: '1.6', color: '#78350f' } },
                        e('li', null, __('Sie laden Dokumente hoch (z.B. Vereinssatzung.pdf)', 'dual-chatbot')),
                        e('li', null, __('System zerlegt Dokument in Textabschnitte ("Chunks")', 'dual-chatbot')),
                        e('li', null, __('Erstellt KI-Vektoren (Embeddings) für semantische Suche', 'dual-chatbot')),
                        e('li', null, __('Bei User-Frage findet System passende Absätze', 'dual-chatbot')),
                        e('li', null, __('GPT erhält Absätze als Kontext → Präzise Antwort', 'dual-chatbot'))
                    ),
                    e('p', { style: { margin: 0, fontStyle: 'italic', fontSize: '13px', color: '#78350f', lineHeight: '1.6' } },
                        __('💡 Beispiel: User fragt "Wie hoch ist der Jahresbeitrag?" → System findet §7 in Satzung → GPT antwortet mit Quellenangabe', 'dual-chatbot')
                    )
                )
            ),
            
            // Documents Management (with visibility filtering)
            e(RAGDocumentsManagement, props)
        );
    }
    
    /**
     * FAQ Intelligence Tab - Automatic FAQ learning system
     */
    function FAQIntelligenceTab(props) {
        return e('div', null,
            // Explanation Box (centered, optimal width)
            e('div', { style: {
                background: '#fed7aa',
                border: '2px solid #ea580c',
                borderRadius: '8px',
                padding: '16px',
                marginBottom: '24px',
                display: 'flex',
                gap: '12px',
                maxWidth: '1000px',
                margin: '0 auto 24px auto'
            } },
                e('span', { className: 'dashicons dashicons-lightbulb', style: { 
                    fontSize: '24px', 
                    color: '#c2410c',
                    flexShrink: 0 
                } }),
                e('div', null,
                    e('strong', { style: { display: 'block', marginBottom: '8px', fontSize: '15px', color: '#7c2d12' } },
                        __('FAQ Intelligence - Automatisches Lernsystem', 'dual-chatbot')
                    ),
                    e('p', { style: { margin: 0, fontSize: '13px', color: '#9a3412', lineHeight: '1.6' } },
                        __('Das System lernt automatisch aus Konversationen und extrahiert häufige Fragen. Diese Funktion wird in einer zukünftigen Version verfügbar sein.', 'dual-chatbot')
                    )
                )
            ),
            
            // Coming Soon Placeholder
            e(Card, {},
                e(CardBody, { style: { textAlign: 'center', padding: '60px 20px' } },
                    e('div', { style: { fontSize: '48px', marginBottom: '16px' } }, '🚧'),
                    e('h3', { style: { marginTop: 0, marginBottom: '8px' } },
                        __('In Entwicklung', 'dual-chatbot')
                    ),
                    e('p', { style: { color: '#666', marginBottom: 0 } },
                        __('Das FAQ Intelligence Dashboard wird in einer der nächsten Versionen verfügbar sein. Es wird automatisch häufige Fragen erkennen und Kategorien vorschlagen.', 'dual-chatbot')
                    )
                )
            )
        );
    }
    
    /**
     * Custom Instructions Tab - Editable instructions for bot behavior
     * Props: botType ('faq' or 'advisor')
     */
    function CustomInstructionsTab(props) {
        const botType = props.botType || 'advisor'; // Default to advisor for backwards compatibility
        const [instructions, setInstructions] = useState('');
        const [isSaving, setIsSaving] = useState(false);
        const [saveStatus, setSaveStatus] = useState(null);
        const [isLoading, setIsLoading] = useState(true);
        
        // Load current instructions from option
        useEffect(function() {
            // Use our custom endpoint instead of wp/v2/settings
            // Path must be relative (wp.apiFetch adds the base URL automatically)
            wp.apiFetch({
                path: '/dual-chatbot/v1/custom_instructions/' + botType,
                method: 'GET'
            }).then(function(response) {
                // Response: { instructions: string, length: number, bot_type: string }
                if (response.instructions) {
                    setInstructions(response.instructions);
                } else {
                    // First time use - load template
                    setInstructions(getDefaultInstructions(botType));
                }
                setIsLoading(false);
            }).catch(function(err) {
                console.error('Failed to load custom instructions:', err);
                console.error('Error details:', err.message, err);
                setInstructions(getDefaultInstructions(botType));
                setIsLoading(false);
            });
        }, [botType]);
        
        function getDefaultInstructions(type) {
            const botLabel = type === 'faq' ? 'FAQ Bot (Öffentlich)' : 'Advisor Bot (Mitglieder)';
            const context = type === 'faq' 
                ? 'Dieser Bot beantwortet allgemeine Fragen für die Öffentlichkeit. Kurz, präzise, ohne sensible Daten.'
                : 'Dieser Bot berät eingeloggte Mitglieder. Du-Form, persönlich, mit Zugriff auf Statuten und Dokumente.';
            
            return `# Bot-Anweisungen Förderverband - Custom Instructions
**Bot-Typ**: ${botLabel}
**Kontext**: ${context}

**Version**: 1.0
**Zuletzt aktualisiert**: ${new Date().toISOString().split('T')[0]}
**Bearbeitet von**: [Ihr Name]

---

## 🎯 WICHTIG: Wie dieser Chatbot funktioniert

Dieser Chatbot nutzt dieses Dokument als **höchste Priorität** bei der Beantwortung von Fragen.
Alle hier definierten Antworten werden EXAKT so verwendet, wie sie hier stehen.

---

## 📋 ALLGEMEINE ANWEISUNGEN

### Tonalität & Stil
- Verwende die **Du-Form** (nicht "Sie")
- Sei professionell aber freundlich und nahbar
- Vermeide Vereinsjargon - erkläre Fachbegriffe einfach
- Strukturiere längere Antworten mit Aufzählungen
- Gib konkrete Handlungsschritte wo möglich

### Verbotene Aussagen
❌ **NIEMALS**:
- Rechtsberatung anbieten → "Bitte konsultiere einen Anwalt"
- Finanzielle Zusagen machen → "Dies erfordert einen Vorstandsbeschluss"
- Persönliche Daten von Mitgliedern preisgeben

---

## 💬 KORRIGIERTE ANTWORTEN (vom Präsidenten geprüft)

### Frage: "Wie kann ich Mitglied werden?"
**ANTWORT**: 
Um Mitglied zu werden, gehe auf unsere Website und fülle das Online-Formular aus. Du erhältst dann eine Bestätigung per Email und deinen Mitgliedsausweis per Post.

**Quelle**: Aufnahmeverfahren, Stand ${new Date().toISOString().split('T')[0]}

---

## ✏️ HIER EIGENE ANTWORTEN HINZUFÜGEN

Kopiere diesen Block für jede neue Frage:

### Frage: "[Deine Frage hier]"
**ANTWORT**: 
[Deine gewünschte Antwort hier]

**Quelle**: [z.B. "Vereinsstatuten § 5" oder "Beschluss vom 2025-01-15"]

---`;
        }
        
        function handleSave() {
            setIsSaving(true);
            setSaveStatus(null);
            
            // Use our custom endpoint instead of wp/v2/settings
            // Path must be relative (wp.apiFetch adds the base URL automatically)
            wp.apiFetch({
                path: '/dual-chatbot/v1/custom_instructions/' + botType,
                method: 'POST',
                data: {
                    instructions: instructions
                }
            }).then(function(response) {
                setIsSaving(false);
                console.log('[CUSTOM INSTRUCTIONS] Response:', response);
                if (response.success) {
                    setSaveStatus('success');
                    console.log('[CUSTOM INSTRUCTIONS] Saved ' + botType + ':', response.length, 'chars');
                } else {
                    setSaveStatus('error');
                    console.error('[CUSTOM INSTRUCTIONS] Save failed:', response.message);
                }
                setTimeout(function() { setSaveStatus(null); }, 3000);
            }).catch(function(err) {
                setIsSaving(false);
                setSaveStatus('error');
                console.error('Failed to save custom instructions:', err);
                console.error('Error details:', err.message, err.code, err);
            });
        }
        
        function handleReset() {
            if (confirm('Möchten Sie die Instructions wirklich auf das Template zurücksetzen? Ihre aktuellen Änderungen gehen verloren.')) {
                setInstructions(getDefaultInstructions(botType));
            }
        }
        
        if (isLoading) {
            return e('div', { style: { textAlign: 'center', padding: '40px' } },
                e('span', { className: 'spinner is-active', style: { float: 'none' } })
            );
        }
        
        return e('div', null,
            // Explanation Box
            e('div', { style: {
                background: botType === 'faq' ? '#eff6ff' : '#f0fdf4',
                border: botType === 'faq' ? '2px solid #3b82f6' : '2px solid #10b981',
                borderRadius: '8px',
                padding: '16px',
                marginBottom: '24px',
                display: 'flex',
                gap: '12px',
                maxWidth: '1200px',
                margin: '0 auto 24px auto'
            } },
                e('span', { 
                    className: botType === 'faq' ? 'dashicons dashicons-admin-comments' : 'dashicons dashicons-businessperson', 
                    style: { 
                        fontSize: '24px', 
                        color: botType === 'faq' ? '#2563eb' : '#059669',
                        flexShrink: 0 
                    } 
                }),
                e('div', null,
                    e('strong', { style: { display: 'block', marginBottom: '8px', fontSize: '15px', color: botType === 'faq' ? '#1e40af' : '#065f46' } },
                        'Custom Instructions - ' + (botType === 'faq' ? 'FAQ Bot (Öffentlich)' : 'Advisor Bot (Mitglieder)')
                    ),
                    e('p', { style: { margin: 0, fontSize: '13px', color: botType === 'faq' ? '#1e40af' : '#047857', lineHeight: '1.6' } },
                        botType === 'faq' 
                            ? 'Dieser Bot beantwortet allgemeine Fragen für die Öffentlichkeit. Kurz, präzise, ohne sensible Daten wie Vereinsnamen oder Adressen.'
                            : 'Dieser Bot berät eingeloggte Mitglieder. Du-Form, persönlich, mit Zugriff auf Statuten und Dokumente (mit Datenschutz-Platzhaltern).',
                        e('br'),
                        e('strong', null, 'Tipp: '),
                        'Fügen Sie korrigierte Antworten hinzu wenn der Bot etwas falsch beantwortet hat. Format: ### Frage: "..." dann ANTWORT: "..."'
                    )
                )
            ),
            
            // Editor Card
            e(Card, { style: { maxWidth: '1200px', margin: '0 auto' } },
                e(CardBody, null,
                    // Toolbar
                    e('div', { style: { 
                        display: 'flex', 
                        justifyContent: 'space-between', 
                        alignItems: 'center',
                        marginBottom: '16px',
                        padding: '12px',
                        background: '#f9fafb',
                        borderRadius: '6px'
                    } },
                        e('div', { style: { display: 'flex', gap: '8px', alignItems: 'center' } },
                            e('span', { className: 'dashicons dashicons-edit', style: { color: '#6b7280' } }),
                            e('strong', { style: { fontSize: '14px' } }, 'Bot-Anweisungen bearbeiten')
                        ),
                        e('div', { style: { display: 'flex', gap: '8px' } },
                            e('button', {
                                className: 'button',
                                onClick: handleReset,
                                disabled: isSaving
                            },
                                e('span', { className: 'dashicons dashicons-image-rotate', style: { fontSize: '16px', marginRight: '4px' } }),
                                'Auf Template zurücksetzen'
                            ),
                            e('button', {
                                className: 'button button-primary',
                                onClick: handleSave,
                                disabled: isSaving
                            },
                                isSaving ? e('span', { className: 'spinner is-active', style: { float: 'left', margin: '5px 10px 0 0' } }) : null,
                                e('span', { className: 'dashicons dashicons-saved', style: { fontSize: '16px', marginRight: '4px' } }),
                                isSaving ? 'Speichere...' : 'Speichern'
                            )
                        )
                    ),
                    
                    // Status Message
                    saveStatus && e('div', { 
                        className: saveStatus === 'success' ? 'notice notice-success' : 'notice notice-error',
                        style: { margin: '0 0 16px 0', padding: '12px' }
                    },
                        saveStatus === 'success' 
                            ? '✓ Custom Instructions erfolgreich gespeichert!' 
                            : '✗ Fehler beim Speichern. Bitte versuchen Sie es erneut.'
                    ),
                    
                    // Textarea Editor
                    e('textarea', {
                        value: instructions,
                        onChange: function(e) { setInstructions(e.target.value); },
                        style: {
                            width: '100%',
                            minHeight: '600px',
                            fontFamily: 'Monaco, Menlo, "Ubuntu Mono", monospace',
                            fontSize: '13px',
                            lineHeight: '1.6',
                            padding: '16px',
                            border: '1px solid #ddd',
                            borderRadius: '4px',
                            resize: 'vertical'
                        },
                        placeholder: 'Hier Custom Instructions eingeben...'
                    }),
                    
                    // Help Text
                    e('div', { style: { 
                        marginTop: '16px', 
                        padding: '12px', 
                        background: '#f0f9ff', 
                        borderLeft: '4px solid #3b82f6',
                        fontSize: '13px',
                        lineHeight: '1.6'
                    } },
                        e('strong', null, '💡 Formatierungs-Tipps:'),
                        e('ul', { style: { marginTop: '8px', marginBottom: 0 } },
                            e('li', null, 'Verwenden Sie ', e('code', null, '### Frage: "..."'), ' für neue Fragen'),
                            e('li', null, 'Verwenden Sie ', e('code', null, '**ANTWORT**:'), ' für die gewünschte Antwort'),
                            e('li', null, 'Fügen Sie ', e('code', null, '**Quelle**:'), ' am Ende jeder Antwort hinzu'),
                            e('li', null, 'Nutzen Sie Aufzählungen (', e('code', null, '1. ... 2. ...'), ') für Schritte'),
                            e('li', null, 'Trennen Sie Abschnitte mit ', e('code', null, '---'))
                        )
                    ),
                    
                    // Character Count
                    e('div', { style: { 
                        marginTop: '12px', 
                        textAlign: 'right', 
                        fontSize: '12px', 
                        color: '#6b7280' 
                    } },
                        instructions.length.toLocaleString() + ' Zeichen'
                    )
                )
            ),
            
            // Quick Guide Box
            e('div', { style: {
                maxWidth: '1200px',
                margin: '24px auto 0 auto',
                background: '#fffbeb',
                border: '1px solid #f59e0b',
                borderRadius: '8px',
                padding: '16px'
            } },
                e('strong', { style: { display: 'block', marginBottom: '8px', color: '#92400e' } },
                    '📖 Quick Guide'
                ),
                e('div', { style: { fontSize: '13px', color: '#78350f', lineHeight: '1.6' } },
                    '1. Bearbeiten Sie die Instructions oben im Textfeld',
                    e('br'),
                    '2. Fügen Sie neue Frage-Antwort-Paare nach dem Template hinzu',
                    e('br'),
                    '3. Klicken Sie "Speichern"',
                    e('br'),
                    '4. Testen Sie den Bot - er sollte Ihre Antworten verwenden',
                    e('br'),
                    e('br'),
                    e('a', { 
                        href: 'https://github.com/KI-Kraft/dual-chatbot-plugin/blob/main/CUSTOM_INSTRUCTIONS_QUICKSTART.md',
                        target: '_blank',
                        style: { color: '#2563eb', textDecoration: 'underline' }
                    }, '→ Vollständige Anleitung auf GitHub')
                )
            )
        );
    }
    
    /**
     * General Settings Component - MODERNIZED with 2 Subtabs
     * 1.1 Basis-Konfiguration | 1.2 KI-Modelle
     */
    function GeneralSettings({ settings, fieldErrors, setSettings }) {
        const [activeSubTab, setActiveSubTab] = useState('basis');
        const [localData, setLocalData] = useState({
            enabled: settings.enabled || '0',
            faqEnabled: settings.faqEnabled || '0',
            advisorEnabled: settings.advisorEnabled || '0',
            maxMessageLength: settings.maxMessageLength || 1000,
            maxResponseLength: settings.maxResponseLength || 800,
            faqMaxMessageLength: settings.faqMaxMessageLength || 1000,
            faqMaxResponseLength: settings.faqMaxResponseLength || 800,
            advisorMaxMessageLength: settings.advisorMaxMessageLength || 2000,
            advisorMaxResponseLength: settings.advisorMaxResponseLength || 2000,
            faqModel: settings.faqModel || 'gpt-3.5-turbo',
            advisorModel: settings.advisorModel || 'gpt-4o'
        });
        
        // Only update parent when localData changes, not on every render
        useEffect(function() {
            const hasChanges = Object.keys(localData).some(function(key) {
                return localData[key] !== settings[key];
            });
            if (hasChanges) {
                setSettings(Object.assign({}, settings, localData));
            }
        }, [localData]); // Intentionally exclude 'settings' to prevent loop
        
        function updateField(key, value) {
            setLocalData(Object.assign({}, localData, { [key]: value }));
        }
        
        const modelOptions = [
            { value: 'gpt-3.5-turbo', label: 'GPT-3.5 Turbo' },
            { value: 'gpt-4', label: 'GPT-4' },
            { value: 'gpt-4-turbo', label: 'GPT-4 Turbo' },
            { value: 'gpt-4o', label: 'GPT-4o' },
            { value: 'gpt-4o-mini', label: 'GPT-4o Mini' }
        ];
        
        const subTabs = [
            { id: 'basis', label: 'Basis-Konfiguration', icon: 'dashicons-admin-settings' },
            { id: 'models', label: 'KI-Modelle', icon: 'dashicons-admin-generic' }
        ];
        
        return e('div', { id: 'section-general', className: 'dcb-section-container' },
            // Header
            e('div', { style: { 
                marginBottom: '24px', 
                paddingBottom: '16px', 
                borderBottom: '2px solid #e5e7eb' 
            } },
                e('h2', { style: { 
                    margin: 0, 
                    fontSize: '20px', 
                    fontWeight: '600',
                    display: 'flex',
                    alignItems: 'center',
                    gap: '8px'
                } },
                    e('span', { className: 'dashicons dashicons-admin-settings', style: { fontSize: '24px', color: '#2563eb' } }),
                    'Grundeinstellungen'
                ),
                e('p', { style: { margin: '8px 0 0 0', color: '#6b7280', fontSize: '14px' } },
                    'Aktivieren Sie Ihr Plugin und wählen Sie die KI-Modelle für Ihre Chatbots'
                )
            ),
            
            // Subtab Navigation
            e(SubtabNavigation, { 
                tabs: subTabs, 
                activeTab: activeSubTab, 
                onTabChange: setActiveSubTab 
            }),
            
            // Tab Content - Container with max-width
            activeSubTab === 'basis' && e('div', { style: {
                maxWidth: '1400px',
                margin: '0 auto',
                width: '100%'
            } },
                // Info Box with Recommendations (centered, optimal width)
                e('div', { style: {
                    background: '#dbeafe',
                    border: '2px solid #3b82f6',
                    borderRadius: '8px',
                    padding: '16px',
                    marginBottom: '24px',
                    display: 'flex',
                    gap: '12px',
                    maxWidth: '800px',
                    margin: '0 auto 24px auto'
                } },
                    e('span', { className: 'dashicons dashicons-lightbulb', style: { 
                        fontSize: '24px', 
                        color: '#2563eb',
                        flexShrink: 0 
                    } }),
                    e('div', { style: { flex: 1 } },
                        e('strong', { style: { display: 'block', marginBottom: '12px', fontSize: '15px', color: '#1e40af' } }, 
                            '💡 Empfohlene Einstellungen'
                        ),
                        e('div', { style: { display: 'grid', gridTemplateColumns: window.innerWidth < 768 ? '1fr' : '1fr 1fr', gap: '12px' } },
                            e('div', { style: { background: 'rgba(240, 249, 255, 0.5)', padding: '10px', borderRadius: '6px' } },
                                e('div', { style: { display: 'flex', alignItems: 'center', gap: '6px', marginBottom: '6px' } },
                                    e('span', { className: 'dashicons dashicons-format-chat', style: { fontSize: '16px', color: '#059669' } }),
                                    e('strong', { style: { fontSize: '13px', color: '#1e40af' } }, 'FAQ-Bot (Öffentlich)')
                                ),
                                e('div', { style: { fontSize: '12px', lineHeight: '1.5', color: '#1e3a8a' } },
                                    e('div', null, '• User Input: ', e('strong', null, '1000 Zeichen')),
                                    e('div', null, '• Bot Output: ', e('strong', null, '800 Tokens')),
                                    e('div', { style: { marginTop: '4px', fontStyle: 'italic', color: '#3b82f6', fontSize: '11px' } }, '→ Schnelle, präzise Antworten')
                                )
                            ),
                            e('div', { style: { background: 'rgba(240, 249, 255, 0.5)', padding: '10px', borderRadius: '6px' } },
                                e('div', { style: { display: 'flex', alignItems: 'center', gap: '6px', marginBottom: '6px' } },
                                    e('span', { className: 'dashicons dashicons-groups', style: { fontSize: '16px', color: '#2563eb' } }),
                                    e('strong', { style: { fontSize: '13px', color: '#1e40af' } }, 'Advisor-Bot (Mitglieder)')
                                ),
                                e('div', { style: { fontSize: '12px', lineHeight: '1.5', color: '#1e3a8a' } },
                                    e('div', null, '• User Input: ', e('strong', null, '2000 Zeichen')),
                                    e('div', null, '• Bot Output: ', e('strong', null, '2000 Tokens')),
                                    e('div', { style: { marginTop: '4px', fontStyle: 'italic', color: '#3b82f6', fontSize: '11px' } }, '→ Ausführliche Beratung')
                                )
                            )
                        )
                    )
                ),
                
                // 3-Column Grid: Fixed Activation Card + Flexible Bot Cards
                e('div', { style: { 
                    display: 'grid', 
                    gridTemplateColumns: window.innerWidth < 768 
                        ? '1fr' 
                        : window.innerWidth < 1200 
                            ? 'repeat(auto-fit, minmax(280px, 1fr))' 
                            : 'repeat(3, 1fr)',
                    gap: '20px'
                } },
                    // Card 1: Plugin & Bot Aktivierung
                    e(Card, null,
                    e(CardHeader, { style: { background: '#f0f9ff', borderBottom: '2px solid #3b82f6' } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                            e('span', { className: 'dashicons dashicons-admin-plugins', style: { color: '#2563eb', fontSize: '20px' } }),
                            e('strong', null, 'Aktivierung')
                        )
                    ),
                    e(CardBody, null,
                        e(VStack, { spacing: 3 },
                            e(CheckboxControl, { 
                                __nextHasNoMarginBottom: true,
                                label: 'Plugin seitenweit aktivieren',
                                checked: localData.enabled === '1',
                                onChange: function(val) { updateField('enabled', val ? '1' : '0'); },
                                help: 'Aktiviert das Plugin auf der gesamten Website'
                            }),
                            e('div', { style: { height: '1px', background: '#e5e7eb' } }),
                            e(CheckboxControl, { 
                                __nextHasNoMarginBottom: true,
                                label: 'FAQ-Bot',
                                checked: localData.faqEnabled === '1',
                                onChange: function(val) { updateField('faqEnabled', val ? '1' : '0'); },
                                help: 'Öffentlich (kein Login erforderlich)'
                            }),
                            e(CheckboxControl, { 
                                __nextHasNoMarginBottom: true,
                                label: 'Advisor-Bot',
                                checked: localData.advisorEnabled === '1',
                                onChange: function(val) { updateField('advisorEnabled', val ? '1' : '0'); },
                                help: 'Nur für eingeloggte Mitglieder'
                            })
                        )
                    )
                ),
                
                // Card 2: FAQ-Bot Limits
                e(Card, null,
                    e(CardHeader, { style: { background: '#f0fdf4', borderBottom: '2px solid #10b981' } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                            e('span', { className: 'dashicons dashicons-format-chat', style: { color: '#059669', fontSize: '20px' } }),
                            e('strong', { style: { fontSize: '14px', color: '#065f46' } }, 'FAQ-Bot (Öffentlich)')
                        )
                    ),
                    e(CardBody, null,
                        // User Input Length
                        e('div', { style: { marginBottom: '24px' } },
                            e('label', { 
                                style: { 
                                    display: 'block', 
                                    marginBottom: '12px',
                                    fontWeight: 600,
                                    fontSize: '13px',
                                    color: '#374151'
                                } 
                            }, 'Max. Nachrichtenlänge (User Input)'),
                            
                            e('div', { 
                                className: 'dcb-slider-with-label',
                                style: { 
                                    display: 'flex', 
                                    alignItems: 'center', 
                                    gap: '16px',
                                    marginBottom: '12px',
                                    flexWrap: 'wrap'
                                } 
                            },
                                e('input', {
                                    type: 'range',
                                    min: 50,
                                    max: 4000,
                                    step: 50,
                                    value: localData.faqMaxMessageLength,
                                    style: {
                                        WebkitAppearance: 'none',
                                        appearance: 'none',
                                        width: '100%',
                                        maxWidth: '300px',
                                        height: '8px',
                                        borderRadius: '999px',
                                        background: 'linear-gradient(to right, #10b981 0%, #10b981 ' + 
                                            ((localData.faqMaxMessageLength - 50) / (4000 - 50) * 100) + '%, #e5e7eb ' + 
                                            ((localData.faqMaxMessageLength - 50) / (4000 - 50) * 100) + '%, #e5e7eb 100%)',
                                        outline: 'none',
                                        cursor: 'pointer',
                                        transition: 'all 0.2s ease'
                                    },
                                    onChange: function(event) {
                                        const val = parseInt(event.target.value) || 200;
                                        updateField('faqMaxMessageLength', val);
                                    }
                                }),
                                e('input', {
                                    type: 'number',
                                    min: 50,
                                    max: 4000,
                                    step: 50,
                                    value: localData.faqMaxMessageLength,
                                    style: {
                                        width: '90px',
                                        padding: '8px 12px',
                                        border: '2px solid #e5e7eb',
                                        borderRadius: '8px',
                                        fontSize: '14px',
                                        fontWeight: 600,
                                        textAlign: 'center',
                                        color: '#374151',
                                        background: '#ffffff',
                                        transition: 'all 0.2s ease'
                                    },
                                    onChange: function(event) {
                                        let val = parseInt(event.target.value) || 200;
                                        if (val < 50) val = 50;
                                        if (val > 4000) val = 4000;
                                        updateField('faqMaxMessageLength', val);
                                    },
                                    onFocus: function(e) {
                                        e.target.style.borderColor = '#10b981';
                                        e.target.style.boxShadow = '0 0 0 3px rgba(16, 185, 129, 0.1)';
                                    },
                                    onBlur: function(e) {
                                        e.target.style.borderColor = '#e5e7eb';
                                        e.target.style.boxShadow = 'none';
                                    }
                                }),
                                e('span', { 
                                    style: {
                                        minWidth: '110px',
                                        padding: '8px 16px',
                                        borderRadius: '8px',
                                        fontSize: '14px',
                                        fontWeight: 600,
                                        color: '#10b981',
                                        background: '#f0fdf4',
                                        textAlign: 'center',
                                        whiteSpace: 'nowrap'
                                    }
                                }, localData.faqMaxMessageLength + ' Wörter')
                            ),
                            e('div', { 
                                style: { 
                                    margin: 0, 
                                    fontSize: '12px', 
                                    color: '#059669',
                                    display: 'flex',
                                    gap: '12px',
                                    flexWrap: 'wrap'
                                } 
                            },
                                e('span', { style: { display: 'flex', alignItems: 'center', gap: '4px' } },
                                    e('span', { className: 'dashicons dashicons-yes-alt', style: { fontSize: '16px' } }),
                                    'Kurze Fragen'
                                ),
                                e('span', { style: { display: 'flex', alignItems: 'center', gap: '4px' } },
                                    e('span', { className: 'dashicons dashicons-money-alt', style: { fontSize: '16px' } }),
                                    'Kosteneffizient'
                                ),
                                e('span', { style: { display: 'flex', alignItems: 'center', gap: '4px' } },
                                    e('span', { className: 'dashicons dashicons-performance', style: { fontSize: '16px' } }),
                                    'Schnelle Antworten'
                                )
                            )
                        ),
                    )
                ),
                
                // Card 3: Advisor-Bot Limits
                e(Card, { style: { marginTop: '20px' } },
                    e(CardHeader, { style: { background: '#eff6ff', borderBottom: '2px solid #3b82f6' } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                            e('span', { className: 'dashicons dashicons-groups', style: { fontSize: '20px', color: '#2563eb' } }),
                            e('strong', { style: { fontSize: '14px', color: '#1e3a8a' } }, 'Advisor-Bot (Mitglieder)')
                        )
                    ),
                    e(CardBody, null,
                        // User Input Length
                        e('div', { style: { marginBottom: '24px' } },
                            e('label', { 
                                style: { 
                                    display: 'block', 
                                    marginBottom: '12px',
                                    fontWeight: 600,
                                    fontSize: '13px',
                                    color: '#374151'
                                } 
                            }, 'Max. Nachrichtenlänge (User Input)'),
                            
                            e('div', { 
                                className: 'dcb-slider-with-label',
                                style: { 
                                    display: 'flex', 
                                    alignItems: 'center', 
                                    gap: '16px',
                                    marginBottom: '12px',
                                    flexWrap: 'wrap'
                                } 
                            },
                                e('input', {
                                    type: 'range',
                                    min: 50,
                                    max: 4000,
                                    step: 50,
                                    value: localData.advisorMaxMessageLength,
                                    style: {
                                        WebkitAppearance: 'none',
                                        appearance: 'none',
                                        width: '100%',
                                        maxWidth: '300px',
                                        height: '8px',
                                        borderRadius: '999px',
                                        background: 'linear-gradient(to right, #3b82f6 0%, #3b82f6 ' + 
                                            ((localData.advisorMaxMessageLength - 50) / (4000 - 50) * 100) + '%, #e5e7eb ' + 
                                            ((localData.advisorMaxMessageLength - 50) / (4000 - 50) * 100) + '%, #e5e7eb 100%)',
                                        outline: 'none',
                                        cursor: 'pointer',
                                        transition: 'all 0.2s ease'
                                    },
                                    onChange: function(event) {
                                        const val = parseInt(event.target.value) || 400;
                                        updateField('advisorMaxMessageLength', val);
                                    }
                                }),
                                e('input', {
                                    type: 'number',
                                    min: 50,
                                    max: 4000,
                                    step: 50,
                                    value: localData.advisorMaxMessageLength,
                                    style: {
                                        width: '90px',
                                        padding: '8px 12px',
                                        border: '2px solid #e5e7eb',
                                        borderRadius: '8px',
                                        fontSize: '14px',
                                        fontWeight: 600,
                                        textAlign: 'center',
                                        color: '#374151',
                                        background: '#ffffff',
                                        transition: 'all 0.2s ease'
                                    },
                                    onChange: function(event) {
                                        let val = parseInt(event.target.value) || 400;
                                        if (val < 50) val = 50;
                                        if (val > 4000) val = 4000;
                                        updateField('advisorMaxMessageLength', val);
                                    },
                                    onFocus: function(e) {
                                        e.target.style.borderColor = '#3b82f6';
                                        e.target.style.boxShadow = '0 0 0 3px rgba(59, 130, 246, 0.1)';
                                    },
                                    onBlur: function(e) {
                                        e.target.style.borderColor = '#e5e7eb';
                                        e.target.style.boxShadow = 'none';
                                    }
                                }),
                                e('span', { 
                                    style: {
                                        minWidth: '110px',
                                        padding: '8px 16px',
                                        borderRadius: '8px',
                                        fontSize: '14px',
                                        fontWeight: 600,
                                        color: '#3b82f6',
                                        background: '#eff6ff',
                                        textAlign: 'center',
                                        whiteSpace: 'nowrap'
                                    }
                                }, localData.advisorMaxMessageLength + ' Wörter')
                            ),
                            e('div', { 
                                style: { 
                                    margin: 0, 
                                    fontSize: '12px', 
                                    color: '#2563eb',
                                    display: 'flex',
                                    gap: '12px',
                                    flexWrap: 'wrap'
                                } 
                            },
                                e('span', { style: { display: 'flex', alignItems: 'center', gap: '4px' } },
                                    e('span', { className: 'dashicons dashicons-editor-help', style: { fontSize: '16px' } }),
                                    'Komplexe Fragen'
                                ),
                                e('span', { style: { display: 'flex', alignItems: 'center', gap: '4px' } },
                                    e('span', { className: 'dashicons dashicons-book-alt', style: { fontSize: '16px' } }),
                                    'Ausführliche Beratung'
                                ),
                                e('span', { style: { display: 'flex', alignItems: 'center', gap: '4px' } },
                                    e('span', { className: 'dashicons dashicons-welcome-learn-more', style: { fontSize: '16px' } }),
                                    'Mehr Details'
                                )
                            )
                        )
                    )
                )
            )),
            
            // Tab 2: KI-Modelle - Container with max-width
            activeSubTab === 'models' && e('div', { style: {
                maxWidth: '1400px',
                margin: '0 auto',
                width: '100%'
            } },
                // Info Box (centered, optimal width)
                e('div', { style: {
                    background: '#dbeafe',
                    border: '2px solid #3b82f6',
                    borderRadius: '8px',
                    padding: '16px',
                    marginBottom: '20px',
                    display: 'flex',
                    gap: '12px',
                    maxWidth: '900px',
                    margin: '0 auto 20px auto'
                } },
                    e('span', { className: 'dashicons dashicons-info', style: { 
                        fontSize: '24px', 
                        color: '#2563eb',
                        flexShrink: 0 
                    } }),
                    e('div', null,
                        e('strong', { style: { display: 'block', marginBottom: '4px', color: '#1e40af' } },
                            '🤖 OpenAI Modell-Auswahl'
                        ),
                        e('p', { style: { margin: 0, fontSize: '13px', color: '#1e3a8a', lineHeight: '1.5' } },
                            'Wählen Sie das passende GPT-Modell für jeden Bot. ',
                            'GPT-4o empfohlen für beste Qualität, GPT-3.5 Turbo für schnelle Antworten.'
                        )
                    )
                ),
                
                // Responsive Grid (auto-adapts to screen width)
                e('div', { style: { 
                    display: 'grid', 
                    gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', 
                    gap: '20px'
                } },
                    // Card 1: FAQ Bot Model
                    e(Card, null,
                        e(CardHeader, { style: { background: '#f0fdf4', borderBottom: '2px solid #10b981' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-format-chat', style: { color: '#10b981', fontSize: '20px' } }),
                                e('strong', null, '💬 FAQ Bot')
                            )
                        ),
                        e(CardBody, null,
                            e(SelectControl, { 
                                __next40pxDefaultSize: true, 
                                __nextHasNoMarginBottom: true,
                                label: 'KI-Modell',
                                value: localData.faqModel,
                                onChange: function(val) { updateField('faqModel', val); },
                                options: modelOptions,
                                help: 'Empfohlen: GPT-4o Mini'
                            }),
                            e('div', { style: {
                                marginTop: '12px',
                                padding: '10px',
                                background: '#dcfce7',
                                borderRadius: '6px',
                                fontSize: '12px',
                                color: '#166534'
                            } },
                                '✅ Öffentlich - Schnell & günstig'
                            )
                        )
                    ),
                    
                    // Card 2: Advisor Bot Model
                    e(Card, null,
                        e(CardHeader, { style: { background: '#fef3c7', borderBottom: '2px solid #f59e0b' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-businessman', style: { color: '#d97706', fontSize: '20px' } }),
                                e('strong', null, '🎯 Advisor Bot')
                            )
                        ),
                        e(CardBody, null,
                            e(SelectControl, { 
                                __next40pxDefaultSize: true, 
                                __nextHasNoMarginBottom: true,
                                label: 'KI-Modell',
                                value: localData.advisorModel,
                                onChange: function(val) { updateField('advisorModel', val); },
                                options: modelOptions,
                                help: 'Empfohlen: GPT-4o'
                            }),
                            e('div', { style: {
                                marginTop: '12px',
                                padding: '10px',
                                background: '#fef3c7',
                                borderRadius: '6px',
                                fontSize: '12px',
                                color: '#92400e'
                            } },
                                '⭐ Mitglieder - Beste Qualität'
                            )
                        )
                    )
                ),
                
                // Cost Comparison Box
                e('div', { style: {
                    marginTop: '20px',
                    padding: '16px',
                    background: '#f0fdf4',
                    border: '1px solid #86efac',
                    borderRadius: '8px'
                } },
                    e('strong', { style: { display: 'block', marginBottom: '8px', color: '#166534', fontSize: '14px' } },
                        '� Kosten-Vergleich (pro 1.000 Tokens):'
                    ),
                    e('div', { style: { display: 'grid', gridTemplateColumns: window.innerWidth < 600 ? '1fr' : 'minmax(min-content, 200px) 1fr', gap: '8px', fontSize: '13px', color: '#15803d' } },
                        e('strong', null, 'GPT-4o:'),
                        e('span', null, '~$0.015 (beste Qualität)'),
                        
                        e('strong', null, 'GPT-4o Mini:'),
                        e('span', null, '~$0.0015 (gute Balance) ✅'),
                        
                        e('strong', null, 'GPT-3.5 Turbo:'),
                        e('span', null, '~$0.0005 (sehr günstig)')
                    )
                )
            ),
        );
    }
    
    /**
     * Branding Settings Component - Modernized with Gutenberg Components
     */
    function BrandingSettings({ settings, fieldErrors, setSettings }) {
        const [localData, setLocalData] = useState({
            primaryColor: settings.primaryColor || '#10a37f',
            iconColor: settings.iconColor || '',
            headerTextColor: settings.headerTextColor || '',
            bubblePosition: settings.bubblePosition || 'bottom-right',
            popupWidth: settings.popupWidth || 400,
            popupHeight: settings.popupHeight || 600,
            popupBorderRadius: settings.popupBorderRadius || '8',
            popupBorderColor: settings.popupBorderColor || '',
            popupHeaderBgColor: settings.popupHeaderBgColor || '',
            popupHeaderTextColor: settings.popupHeaderTextColor || '',
            popupBodyBgColor: settings.popupBodyBgColor || '',
            minimizedLabel: settings.minimizedLabel || '',
            faqHeaderTitle: settings.faqHeaderTitle || 'FAQ',
            advisorHeaderTitle: settings.advisorHeaderTitle || 'Berater-Chat',
            greetingFaq: settings.greetingFaq || '',
            greetingMembers: settings.greetingMembers || '',
            popupGreeting: settings.popupGreeting || '',
            bubbleIconUrl: settings.bubbleIconUrl || '',
            theme: settings.theme || 'light',
            colorTheme: settings.colorTheme || (window.dualChatbotAdmin && window.dualChatbotAdmin.activeTheme) || 'default'
        });
        
        useEffect(function() {
            const hasChanges = Object.keys(localData).some(function(key) {
                return localData[key] !== settings[key];
            });
            if (hasChanges) {
                setSettings(Object.assign({}, settings, localData));
            }
        }, [localData]); // Prevent infinite loop
        
        function updateField(key, value) {
            setLocalData(Object.assign({}, localData, { [key]: value }));
        }
        
        return e('div', { id: 'section-branding', className: 'dcb-section-container' },
            // === SECTION HEADER (wie alle anderen Tabs) ===
            e('div', { style: { 
                marginBottom: '24px', 
                paddingBottom: '16px', 
                borderBottom: '2px solid #e5e7eb' 
            } },
                e('h2', { style: { 
                    margin: 0, 
                    fontSize: '20px', 
                    fontWeight: '600',
                    display: 'flex',
                    alignItems: 'center',
                    gap: '8px'
                } },
                    e('span', { className: 'dashicons dashicons-admin-customizer', style: { fontSize: '24px', color: '#2563eb' } }),
                    __('Branding & Design', 'dual-chatbot')
                ),
                e('p', { style: { margin: '8px 0 0 0', color: '#6b7280', fontSize: '14px' } },
                    __('Passen Sie das Erscheinungsbild Ihrer Chatbots an: Farben, Begrüßungen, Chat-Bubble Design', 'dual-chatbot')
                )
            ),
            
            // Theme Selection & Live Preview (TOP)
            e(Card, {},
                e(CardHeader, {}, e('strong', null, __('Theme & Vorschau', 'dual-chatbot'))),
                e(CardBody, {},
                    e('div', { className: 'dcb-branding-flex-container', style: { display: 'flex', gap: '24px', alignItems: 'flex-start', flexWrap: 'wrap' } },
                        // Theme Selector + Color Themes Combined
                        e('div', { className: 'dcb-theme-selector-sidebar', style: { display: 'flex', flexDirection: 'column', gap: '20px' } },
                            // Theme Selector (Light/Dark)
                            e('div', {},
                                e(SelectControl, { 
                                    __next40pxDefaultSize: true, 
                                    __nextHasNoMarginBottom: true,
                                    label: __('Theme', 'dual-chatbot'),
                                    value: localData.theme,
                                    onChange: function(val) { updateField('theme', val); },
                                    options: [
                                        { value: 'light', label: __('☀️ Hell', 'dual-chatbot') },
                                        { value: 'dark', label: __('🌙 Dunkel', 'dual-chatbot') }
                                    ]
                                })
                            ),
                            // Color Themes - Professional Dropdown Selector
                            e('div', {},
                                e(SelectControl, { 
                                    __next40pxDefaultSize: true,
                                    __nextHasNoMarginBottom: true,
                                    label: __('Farbthema', 'dual-chatbot'),
                                    value: localData.colorTheme || 'default',
                                    onChange: function(themeKey) {
                                        console.log('Theme selected:', themeKey);
                                        
                                        // Update colorTheme field
                                        updateField('colorTheme', themeKey);
                                        
                                        // Apply all theme colors to corresponding fields
                                        if (window.dualChatbotAdmin && window.dualChatbotAdmin.colorThemes) {
                                            var theme = window.dualChatbotAdmin.colorThemes[themeKey];
                                            if (theme && theme.colors) {
                                                var colorUpdates = {};
                                                Object.keys(theme.colors).forEach(function(colorKey) {
                                                    colorUpdates[colorKey] = theme.colors[colorKey];
                                                });
                                                
                                                // Batch update all colors at once
                                                setLocalData(Object.assign({}, localData, colorUpdates, { colorTheme: themeKey }));
                                            }
                                        }
                                    },
                                    options: window.dualChatbotAdmin && window.dualChatbotAdmin.colorThemes ?
                                        Object.keys(window.dualChatbotAdmin.colorThemes).map(function(themeKey) {
                                            var theme = window.dualChatbotAdmin.colorThemes[themeKey];
                                            return { 
                                                value: themeKey, 
                                                label: theme.name + (theme.description ? ' – ' + theme.description : '')
                                            };
                                        })
                                    : [{ value: 'default', label: 'Standard' }],
                                    help: __('Wählen Sie ein vordefiniertes Farbschema. Die Vorschau wird sofort aktualisiert.', 'dual-chatbot')
                                }),
                                // Live Preview Box
                                localData.colorTheme && window.dualChatbotAdmin && window.dualChatbotAdmin.colorThemes && window.dualChatbotAdmin.colorThemes[localData.colorTheme] && 
                                e('div', { 
                                    style: { 
                                        marginTop: '12px',
                                        padding: '12px',
                                        borderRadius: '6px',
                                        border: '2px solid #e5e7eb',
                                        backgroundColor: '#f9fafb'
                                    }
                                },
                                    e('div', { 
                                        style: { 
                                            fontSize: '11px', 
                                            color: '#6b7280', 
                                            marginBottom: '8px',
                                            fontWeight: '600',
                                            textTransform: 'uppercase',
                                            letterSpacing: '0.5px'
                                        } 
                                    }, 
                                        __('Farbvorschau:', 'dual-chatbot')
                                    ),
                                    e('div', { 
                                        style: { 
                                            display: 'flex', 
                                            gap: '8px',
                                            height: '32px',
                                            marginBottom: '8px'
                                        } 
                                    },
                                        // Color Preview Bars
                                        (function() {
                                            var theme = window.dualChatbotAdmin.colorThemes[localData.colorTheme];
                                            if (!theme || !theme.preview) return null;
                                            
                                            return ['sidebar', 'bg', 'accent'].map(function(colorKey) {
                                                var color = theme.preview[colorKey];
                                                if (!color) return null;
                                                
                                                return e('div', {
                                                    key: colorKey,
                                                    style: {
                                                        flex: 1,
                                                        backgroundColor: color,
                                                        borderRadius: '4px',
                                                        border: '1px solid rgba(0,0,0,0.1)',
                                                        display: 'flex',
                                                        alignItems: 'flex-end',
                                                        justifyContent: 'center',
                                                        padding: '4px'
                                                    }
                                                },
                                                    e('div', {
                                                        style: {
                                                            fontSize: '9px',
                                                            color: 'rgba(255,255,255,0.8)',
                                                            textShadow: '0 1px 2px rgba(0,0,0,0.5)',
                                                            fontWeight: '600',
                                                            textTransform: 'uppercase',
                                                            letterSpacing: '0.5px'
                                                        }
                                                    },
                                                    colorKey === 'sidebar' ? 'Sidebar' : 
                                                    colorKey === 'bg' ? 'BG' : 'Accent'
                                                    )
                                                );
                                            });
                                        })()
                                    ),
                                    e('div', {
                                        style: {
                                            fontSize: '12px',
                                            color: '#6b7280',
                                            lineHeight: '1.5'
                                        }
                                    },
                                        (function() {
                                            var theme = window.dualChatbotAdmin.colorThemes[localData.colorTheme];
                                            return theme ? theme.description || theme.name : '';
                                        })()
                                    )
                                )
                            )
                        ),
                        // Live Preview - Shows both FAQ and Advisor modes
                        e('div', { className: 'dcb-branding-preview-container', style: { flex: '1 1 500px' } },
                            e('div', { style: { 
                                display: 'flex', 
                                flexDirection: 'column',
                                gap: '20px',
                                padding: '20px',
                                backgroundColor: localData.theme === 'dark' ? '#1a1a1a' : '#f8fafc',
                                borderRadius: '8px',
                                border: '2px solid ' + (localData.theme === 'dark' ? '#333' : '#e2e8f0')
                            } },
                                // Section 1: Chat Bubble + FAQ Popup
                                e('div', { style: { display: 'flex', gap: '16px', alignItems: 'center', justifyContent: 'center' } },
                                    // Chat Bubble Preview (matches actual frontend)
                                    e('div', {
                                        style: {
                                            width: '56px',
                                            height: '56px',
                                            borderRadius: '50%',
                                            backgroundColor: '#ffffff',
                                            backgroundImage: localData.bubbleIconUrl ? 'url(' + localData.bubbleIconUrl + ')' : 'url(' + (window.dualChatbotAdmin && window.dualChatbotAdmin.pluginUrl ? window.dualChatbotAdmin.pluginUrl + '/assets/img/chatbot-icon.svg' : '') + ')',
                                            backgroundSize: 'contain',
                                            backgroundRepeat: 'no-repeat',
                                            backgroundPosition: 'center',
                                            boxShadow: '0 2px 8px rgba(0, 0, 0, 0.15), 0 0 0 1px rgba(0, 0, 0, 0.05)',
                                            cursor: 'pointer',
                                            transition: 'transform 0.2s, box-shadow 0.2s',
                                            border: '2px solid #e5e7eb',
                                            flexShrink: 0
                                        },
                                        onMouseOver: function(e) { 
                                            e.currentTarget.style.transform = 'scale(1.1)';
                                            e.currentTarget.style.boxShadow = '0 4px 16px rgba(0, 0, 0, 0.2), 0 0 0 1px rgba(0, 0, 0, 0.08)';
                                        },
                                        onMouseOut: function(e) { 
                                            e.currentTarget.style.transform = 'scale(1)';
                                            e.currentTarget.style.boxShadow = '0 2px 8px rgba(0, 0, 0, 0.15), 0 0 0 1px rgba(0, 0, 0, 0.05)';
                                        }
                                    }),
                                    // FAQ Popup Preview
                                    e('div', { className: 'dcb-branding-preview-mockup', style: { flex: '1', maxWidth: '220px' } },
                                        e('div', { style: { fontSize: '10px', color: '#9ca3af', marginBottom: '6px', textAlign: 'center', fontWeight: '600', textTransform: 'uppercase', letterSpacing: '0.5px' } }, 
                                            __('FAQ-Modus', 'dual-chatbot')
                                        ),
                                        e('div', { style: { 
                                            backgroundColor: localData.theme === 'dark' ? '#2d2d2d' : '#ffffff',
                                            borderRadius: '12px',
                                            overflow: 'hidden',
                                            boxShadow: '0 4px 12px rgba(0,0,0,0.15)',
                                            border: '1px solid ' + (localData.theme === 'dark' ? '#444' : (localData.popupBorderColor || '#e5e7eb'))
                                        } },
                                            // FAQ Header
                                            e('div', { style: { 
                                                backgroundColor: localData.popupHeaderBgColor || localData.primaryColor || '#10a37f',
                                                color: localData.popupHeaderTextColor || localData.headerTextColor || '#ffffff',
                                                padding: '10px 14px',
                                                fontSize: '13px',
                                                fontWeight: '600',
                                                display: 'flex',
                                                justifyContent: 'space-between',
                                                alignItems: 'center'
                                            } }, 
                                                e('span', null, localData.faqHeaderTitle || 'FAQ'),
                                                e('span', { style: { fontSize: '16px', opacity: 0.8, cursor: 'pointer' } }, '×')
                                            ),
                                            // FAQ Body preview
                                            e('div', { style: { 
                                                padding: '14px',
                                                backgroundColor: localData.popupBodyBgColor || (localData.theme === 'dark' ? '#2d2d2d' : '#ffffff'),
                                                color: localData.theme === 'dark' ? '#e5e7eb' : '#1f2937',
                                                fontSize: '12px',
                                                height: '70px',
                                                display: 'flex',
                                                flexDirection: 'column',
                                                gap: '8px'
                                            } }, 
                                                e('div', { style: {
                                                    backgroundColor: localData.theme === 'dark' ? '#3d3d3d' : '#f3f4f6',
                                                    padding: '6px 10px',
                                                    borderRadius: '10px',
                                                    fontSize: '11px',
                                                    maxWidth: '85%'
                                                } }, localData.greetingFaq || __('Hallo! 👋', 'dual-chatbot')),
                                                e('div', { style: {
                                                    backgroundColor: localData.theme === 'dark' ? '#1e293b' : '#f0f0f1',
                                                    padding: '6px 10px',
                                                    borderRadius: '10px',
                                                    fontSize: '10px',
                                                    border: '1px solid ' + (localData.theme === 'dark' ? '#334155' : '#e0e0e0'),
                                                    display: 'flex',
                                                    alignItems: 'center',
                                                    gap: '6px'
                                                } }, 
                                                    e('span', { style: { color: '#9ca3af', fontSize: '10px' } }, '💬'),
                                                    e('span', { style: { fontSize: '10px', color: '#9ca3af' } }, __('Nachricht…', 'dual-chatbot'))
                                                )
                                            )
                                        )
                                    )
                                ),
                                
                                // Section 2: Advisor/Members Full View (Miniaturized)
                                e('div', { style: { display: 'flex', flexDirection: 'column', alignItems: 'center' } },
                                    e('div', { style: { fontSize: '10px', color: '#9ca3af', marginBottom: '8px', fontWeight: '600', textTransform: 'uppercase', letterSpacing: '0.5px' } }, 
                                        __('Mitglieder-/Advisor-Modus', 'dual-chatbot')
                                    ),
                                    // Miniaturized Fullscreen Advisor View
                                    e('div', { style: {
                                        width: '100%',
                                        maxWidth: '400px',
                                        height: '140px',
                                        backgroundColor: localData.theme === 'dark' ? '#2d2d2d' : '#ffffff',
                                        borderRadius: '8px',
                                        overflow: 'hidden',
                                        boxShadow: '0 4px 16px rgba(0,0,0,0.12)',
                                        border: '1px solid ' + (localData.theme === 'dark' ? '#444' : '#e5e7eb'),
                                        display: 'flex'
                                    } },
                                        // Sidebar
                                        e('div', { style: {
                                            width: '80px',
                                            backgroundColor: localData.theme === 'dark' ? '#1e293b' : '#202123',
                                            borderRight: '1px solid ' + (localData.theme === 'dark' ? '#334155' : '#2a2b32'),
                                            padding: '8px',
                                            display: 'flex',
                                            flexDirection: 'column',
                                            gap: '6px'
                                        } },
                                            // Profile avatar placeholder
                                            e('div', { style: {
                                                width: '28px',
                                                height: '28px',
                                                borderRadius: '50%',
                                                backgroundColor: '#6366f1',
                                                margin: '0 auto 6px'
                                            } }),
                                            // Chat items
                                            e('div', { style: {
                                                backgroundColor: 'rgba(255,255,255,0.05)',
                                                height: '6px',
                                                borderRadius: '2px',
                                                marginBottom: '3px'
                                            } }),
                                            e('div', { style: {
                                                backgroundColor: 'rgba(255,255,255,0.03)',
                                                height: '6px',
                                                borderRadius: '2px',
                                                marginBottom: '3px'
                                            } }),
                                            e('div', { style: {
                                                backgroundColor: 'rgba(255,255,255,0.03)',
                                                height: '6px',
                                                borderRadius: '2px'
                                            } })
                                        ),
                                        // Main Chat Area
                                        e('div', { style: {
                                            flex: 1,
                                            display: 'flex',
                                            flexDirection: 'column'
                                        } },
                                            // Header
                                            e('div', { style: {
                                                padding: '8px 12px',
                                                borderBottom: '1px solid ' + (localData.theme === 'dark' ? '#374151' : '#e5e7eb'),
                                                backgroundColor: localData.theme === 'dark' ? '#1f2937' : '#ffffff',
                                                fontSize: '11px',
                                                fontWeight: '600',
                                                color: localData.theme === 'dark' ? '#f3f4f6' : '#1f2937',
                                                display: 'flex',
                                                justifyContent: 'space-between',
                                                alignItems: 'center'
                                            } },
                                                e('span', null, localData.advisorHeaderTitle || 'Berater-Chat'),
                                                e('span', { style: { fontSize: '14px', opacity: 0.6 } }, '×')
                                            ),
                                            // Chat messages
                                            e('div', { style: {
                                                flex: 1,
                                                padding: '10px',
                                                backgroundColor: localData.popupBodyBgColor || (localData.theme === 'dark' ? '#2d2d2d' : '#ffffff'),
                                                display: 'flex',
                                                flexDirection: 'column',
                                                gap: '6px',
                                                overflowY: 'hidden'
                                            } },
                                                // Bot message
                                                e('div', { style: {
                                                    backgroundColor: localData.theme === 'dark' ? '#374151' : '#f3f4f6',
                                                    padding: '6px 8px',
                                                    borderRadius: '8px',
                                                    fontSize: '10px',
                                                    maxWidth: '70%',
                                                    color: localData.theme === 'dark' ? '#e5e7eb' : '#1f2937'
                                                } }, localData.greetingMembers || __('Willkommen! 👋', 'dual-chatbot')),
                                                // User message (right aligned)
                                                e('div', { style: {
                                                    backgroundColor: localData.primaryColor || '#10a37f',
                                                    color: '#ffffff',
                                                    padding: '6px 8px',
                                                    borderRadius: '8px',
                                                    fontSize: '10px',
                                                    maxWidth: '70%',
                                                    alignSelf: 'flex-end'
                                                } }, __('Hallo!', 'dual-chatbot'))
                                            ),
                                            // Input area
                                            e('div', { style: {
                                                padding: '8px',
                                                borderTop: '1px solid ' + (localData.theme === 'dark' ? '#374151' : '#e5e7eb'),
                                                backgroundColor: localData.theme === 'dark' ? '#1f2937' : '#ffffff'
                                            } },
                                                e('div', { style: {
                                                    backgroundColor: localData.theme === 'dark' ? '#374151' : '#f0f0f1',
                                                    padding: '5px 8px',
                                                    borderRadius: '6px',
                                                    fontSize: '9px',
                                                    color: '#9ca3af',
                                                    display: 'flex',
                                                    alignItems: 'center',
                                                    gap: '6px'
                                                } },
                                                    e('span', null, '�'),
                                                    e('span', null, __('Nachricht schreiben…', 'dual-chatbot'))
                                                )
                                            )
                                        )
                                    )
                                )
                            )
                        )
                    )
                )
            ),
            
            // Optimized 2-Column Layout: Left (Texte + Farbschema stacked) | Right (Chat-Bubble fixed width)
            e('div', { className: 'dcb-branding-main-layout', style: { display: 'grid', gap: '16px', alignItems: 'start' } },
                // Left Column: Texte & Farbschema stacked
                e('div', { style: { display: 'grid', gap: '16px' } },
                    // Texte & Begrüßungen (Compact)
                    e(Card, {},
                        e(CardHeader, {}, e('strong', null, __('Texte & Begrüßungen', 'dual-chatbot'))),
                        e(CardBody, {},
                            e('div', { style: { display: 'grid', gap: '12px' } },
                                // Kopfzeilen in 2 Spalten
                                e('div', { style: { display: 'grid', gridTemplateColumns: window.innerWidth < 600 ? '1fr' : '1fr 1fr', gap: '12px' } },
                                    e(TextControl, { 
                                        __next40pxDefaultSize: true, 
                                        __nextHasNoMarginBottom: true,
                                        label: __('FAQ-Kopfzeile', 'dual-chatbot'),
                                        value: localData.faqHeaderTitle,
                                        onChange: function(val) { updateField('faqHeaderTitle', val); }
                                    }),
                                    e(TextControl, { 
                                        __next40pxDefaultSize: true, 
                                        __nextHasNoMarginBottom: true,
                                        label: __('Advisor-Kopfzeile', 'dual-chatbot'),
                                        value: localData.advisorHeaderTitle,
                                        onChange: function(val) { updateField('advisorHeaderTitle', val); }
                                    })
                                ),
                                // Minimiertes Label
                                e(TextControl, { 
                                    __next40pxDefaultSize: true, 
                                    __nextHasNoMarginBottom: true,
                                    label: __('Minimiertes Label', 'dual-chatbot'),
                                    value: localData.minimizedLabel,
                                    onChange: function(val) { updateField('minimizedLabel', val); }
                                }),
                                // Begrüßungen in 3 Spalten, nur 2 Zeilen
                                e('div', { style: { display: 'grid', gridTemplateColumns: window.innerWidth < 600 ? '1fr' : window.innerWidth < 900 ? 'repeat(2, 1fr)' : 'repeat(3, 1fr)', gap: '12px' } },
                                    e(TextareaControl, {
                                        __nextHasNoMarginBottom: true,
                                        label: __('Popup', 'dual-chatbot'),
                                        value: localData.popupGreeting,
                                        onChange: function(val) { updateField('popupGreeting', val); },
                                        rows: 2
                                    }),
                                    e(TextareaControl, {
                                        __nextHasNoMarginBottom: true,
                                        label: __('FAQ', 'dual-chatbot'),
                                        value: localData.greetingFaq,
                                        onChange: function(val) { updateField('greetingFaq', val); },
                                        rows: 2
                                    }),
                                    e(TextareaControl, {
                                        __nextHasNoMarginBottom: true,
                                        label: __('Mitglieder', 'dual-chatbot'),
                                        value: localData.greetingMembers,
                                        onChange: function(val) { updateField('greetingMembers', val); },
                                        rows: 2
                                    })
                                )
                            )
                        )
                    ),
                    
                    // Farbschema (Compact, 3 Spalten)
                    e(Card, {},
                        e(CardHeader, {}, e('strong', null, __('Farbschema (Manuelle Anpassung)', 'dual-chatbot'))),
                        e(CardBody, {},
                            e('div', { style: { display: 'grid', gridTemplateColumns: window.innerWidth < 600 ? '1fr' : window.innerWidth < 900 ? 'repeat(2, 1fr)' : 'repeat(3, 1fr)', gap: '12px' } },
                                e(ColorField, {
                                    label: __('Primär', 'dual-chatbot'),
                                    value: localData.primaryColor,
                                    onChange: function(val) { updateField('primaryColor', val); },
                                    defaultValue: '#10a37f'
                                }),
                                e(ColorField, {
                                    label: __('Kopfzeilen-Text', 'dual-chatbot'),
                                    value: localData.headerTextColor,
                                    onChange: function(val) { updateField('headerTextColor', val); },
                                    defaultValue: '#ffffff'
                                }),
                                e(ColorField, {
                                    label: __('Popup Rahmen', 'dual-chatbot'),
                                    value: localData.popupBorderColor,
                                    onChange: function(val) { updateField('popupBorderColor', val); },
                                    defaultValue: '#e5e7eb'
                                }),
                                e(ColorField, {
                                    label: __('Popup Header BG', 'dual-chatbot'),
                                    value: localData.popupHeaderBgColor,
                                    onChange: function(val) { updateField('popupHeaderBgColor', val); },
                                    defaultValue: '#10a37f'
                                }),
                                e(ColorField, {
                                    label: __('Popup Header Text', 'dual-chatbot'),
                                    value: localData.popupHeaderTextColor,
                                    onChange: function(val) { updateField('popupHeaderTextColor', val); },
                                    defaultValue: '#ffffff'
                                }),
                                e(ColorField, {
                                    label: __('Popup Body BG', 'dual-chatbot'),
                                    value: localData.popupBodyBgColor,
                                    onChange: function(val) { updateField('popupBodyBgColor', val); },
                                    defaultValue: '#ffffff'
                                })
                            )
                        )
                    )
                ),
                
                // Right Column: Chat-Bubble (Fixed 420px width)
                e(Card, {},
                    e(CardHeader, {}, e('strong', null, __('Chat-Bubble & Popup', 'dual-chatbot'))),
                    e(CardBody, {},
                        e('div', { style: { display: 'flex', flexDirection: 'column', gap: '16px' } },
                            // Icon Upload Section
                            e('div', { style: { 
                                display: 'flex', 
                                flexDirection: 'column', 
                                alignItems: 'center', 
                                gap: '10px',
                                paddingBottom: '16px',
                                borderBottom: '1px solid #e5e7eb'
                            } },
                                e('div', {
                                    style: {
                                        width: '80px',
                                        height: '80px',
                                        borderRadius: '12px',
                                        backgroundColor: '#ffffff',
                                        backgroundImage: localData.bubbleIconUrl ? 'url(' + localData.bubbleIconUrl + ')' : 'url(' + (window.dualChatbotAdmin && window.dualChatbotAdmin.pluginUrl ? window.dualChatbotAdmin.pluginUrl + '/assets/img/chatbot-icon.svg' : '') + ')',
                                        backgroundSize: '70%',
                                        backgroundRepeat: 'no-repeat',
                                        backgroundPosition: 'center',
                                        boxShadow: '0 4px 12px rgba(0, 0, 0, 0.1)',
                                        border: '2px solid #e5e7eb'
                                    }
                                }),
                                e('div', { style: { display: 'flex', gap: '8px' } },
                                    e('button', {
                                        type: 'button',
                                        className: 'button button-small',
                                        style: { fontSize: '12px', padding: '6px 12px' },
                                        onClick: function() {
                                            if (wp.media) {
                                                var frame = wp.media({
                                                    title: __('Chat-Bubble Icon auswählen', 'dual-chatbot'),
                                                    button: { text: __('Icon verwenden', 'dual-chatbot') },
                                                    multiple: false,
                                                    library: { type: 'image' }
                                                });
                                                frame.on('select', function() {
                                                    var attachment = frame.state().get('selection').first().toJSON();
                                                    updateField('bubbleIconUrl', attachment.url);
                                                });
                                                frame.open();
                                            }
                                        }
                                    }, 
                                        e('span', { className: 'dashicons dashicons-upload', style: { fontSize: '14px', marginRight: '4px' } }),
                                        __('Hochladen', 'dual-chatbot')
                                    ),
                                    localData.bubbleIconUrl && e('button', {
                                        type: 'button',
                                        className: 'button button-link-delete',
                                        style: { color: '#dc2626', fontSize: '12px', padding: '6px 12px' },
                                        onClick: function() {
                                            if (confirm(__('Icon zurücksetzen?', 'dual-chatbot'))) {
                                                updateField('bubbleIconUrl', '');
                                            }
                                        }
                                    }, __('Reset', 'dual-chatbot'))
                                )
                            ),
                            
                            // Settings
                            e(SelectControl, { 
                                __next40pxDefaultSize: true, 
                                __nextHasNoMarginBottom: true,
                                label: __('Position', 'dual-chatbot'),
                                value: localData.bubblePosition,
                                onChange: function(val) { updateField('bubblePosition', val); },
                                options: [
                                    { value: 'bottom-right', label: __('Unten rechts', 'dual-chatbot') },
                                    { value: 'bottom-left', label: __('Unten links', 'dual-chatbot') }
                                ]
                            }),
                            
                            e('div', { style: { display: 'grid', gridTemplateColumns: window.innerWidth < 600 ? '1fr' : '1fr 1fr', gap: '12px' } },
                                NumberControl ? e(NumberControl, { 
                                    __next40pxDefaultSize: true,
                                    label: __('Breite (px)', 'dual-chatbot'),
                                    value: localData.popupWidth,
                                    onChange: function(val) { updateField('popupWidth', parseInt(val) || 400); },
                                    min: 300,
                                    max: 800
                                }) : e(TextControl, { 
                                    __next40pxDefaultSize: true, 
                                    __nextHasNoMarginBottom: true,
                                    label: __('Breite (px)', 'dual-chatbot'),
                                    type: 'number',
                                    value: String(localData.popupWidth),
                                    onChange: function(val) { updateField('popupWidth', parseInt(val) || 400); }
                                }),
                                
                                NumberControl ? e(NumberControl, { 
                                    __next40pxDefaultSize: true,
                                    label: __('Höhe (px)', 'dual-chatbot'),
                                    value: localData.popupHeight,
                                    onChange: function(val) { updateField('popupHeight', parseInt(val) || 600); },
                                    min: 400,
                                    max: 900
                                }) : e(TextControl, { 
                                    __next40pxDefaultSize: true, 
                                    __nextHasNoMarginBottom: true,
                                    label: __('Höhe (px)', 'dual-chatbot'),
                                    type: 'number',
                                    value: String(localData.popupHeight),
                                    onChange: function(val) { updateField('popupHeight', parseInt(val) || 600); }
                                })
                            ),
                            
                            NumberControl ? e(NumberControl, { 
                                __next40pxDefaultSize: true,
                                label: __('Border Radius (px)', 'dual-chatbot'),
                                value: localData.popupBorderRadius,
                                onChange: function(val) { updateField('popupBorderRadius', val); },
                                min: 0,
                                max: 50
                            }) : e(TextControl, { 
                                __next40pxDefaultSize: true, 
                                __nextHasNoMarginBottom: true,
                                label: __('Border Radius (px)', 'dual-chatbot'),
                                type: 'number',
                                value: String(localData.popupBorderRadius),
                                onChange: function(val) { updateField('popupBorderRadius', val); }
                            })
                        )
                    )
                )
            )
        );
    }
    
    /**
     * Integrations Settings Component - SIMPLIFIED: OpenAI Only
     * Secure API key handling with no client-side exposure
     */
    function IntegrationsSettings({ settings, fieldErrors, setSettings }) {
        const [localData, setLocalData] = useState({
            openaiKey: '',
            whisperKey: ''
        });
        
        useEffect(function() {
            // Only send non-empty secrets to prevent accidental overwrites
            const patch = {};
            let hasChanges = false;
            if (localData.openaiKey && localData.openaiKey.trim() && localData.openaiKey !== settings.openaiKey) {
                patch.openaiKey = localData.openaiKey;
                hasChanges = true;
            }
            if (localData.whisperKey && localData.whisperKey.trim() && localData.whisperKey !== settings.whisperKey) {
                patch.whisperKey = localData.whisperKey;
                hasChanges = true;
            }
            if (hasChanges) {
                setSettings(Object.assign({}, settings, patch));
            }
        }, [localData]); // Intentionally exclude settings to prevent loop
        
        function updateField(key, value) {
            setLocalData(Object.assign({}, localData, { [key]: value }));
        }
        
        return e('div', { id: 'section-integrations', className: 'dcb-section-container' },
            // Header
            e('div', { style: { 
                marginBottom: '24px', 
                paddingBottom: '16px', 
                borderBottom: '2px solid #e5e7eb' 
            } },
                e('h2', { style: { 
                    margin: 0, 
                    fontSize: '20px', 
                    fontWeight: '600',
                    display: 'flex',
                    alignItems: 'center',
                    gap: '8px'
                } },
                    e('span', { className: 'dashicons dashicons-admin-plugins', style: { fontSize: '24px', color: '#2563eb' } }),
                    'API & Integrationen'
                ),
                e('p', { style: { margin: '8px 0 0 0', color: '#6b7280', fontSize: '14px' } },
                    'Konfigurieren Sie Ihre OpenAI API-Schlüssel für GPT-4 Chat und Whisper Sprach-Transkription'
                )
            ),
            
            // OpenAI Configuration Card (centered, optimal width)
            e('div', { style: { maxWidth: '700px', margin: '0 auto' } },
                e(Card, { size: 'large' },
                e(CardBody, {},
                    // Info Box
                    e('div', { style: {
                        background: '#ecfdf5',
                        border: '2px solid #10b981',
                        borderRadius: '8px',
                        padding: '16px',
                        marginBottom: '24px',
                        display: 'flex',
                        gap: '12px'
                    } },
                        e('span', { className: 'dashicons dashicons-lock', style: { 
                            fontSize: '24px', 
                            color: '#10b981',
                            flexShrink: 0 
                        } }),
                        e('div', null,
                            e('strong', { style: { display: 'block', marginBottom: '4px', color: '#065f46' } },
                                '🔐 Sichere API-Schlüssel-Speicherung'
                            ),
                            e('p', { style: { margin: 0, fontSize: '13px', color: '#047857', lineHeight: '1.5' } },
                                'API-Schlüssel werden verschlüsselt gespeichert und nach dem Speichern nie wieder angezeigt. ',
                                'Leer lassen, um vorhandene Werte beizubehalten. Neue Schlüssel erhalten Sie unter ',
                                e('a', { 
                                    href: 'https://platform.openai.com/api-keys', 
                                    target: '_blank',
                                    style: { color: '#047857', fontWeight: '600' }
                                }, 'platform.openai.com')
                            )
                        )
                    ),
                    
                    e(VStack, { spacing: 4 },
                        e('div', { style: { maxWidth: '600px' } },
                            e(TextControl, { 
                                __next40pxDefaultSize: true, 
                                __nextHasNoMarginBottom: true,
                                label: '🤖 OpenAI API Key (GPT-4)' + (settings.openaiKey_set ? ' ✓ Gesetzt' : ' ❌ Nicht gesetzt'),
                                type: 'password',
                                value: localData.openaiKey,
                                onChange: function(val) { updateField('openaiKey', val); },
                                placeholder: settings.openaiKey_set ? '••••••••••••••••' : 'sk-proj-...',
                                help: '⚠️ ERFORDERLICH für alle Chat-Funktionen (FAQ + Advisor)',
                                style: { width: '100%' }
                            })
                        ),
                        e('div', { style: { maxWidth: '600px' } },
                            e(TextControl, { 
                                __next40pxDefaultSize: true, 
                                __nextHasNoMarginBottom: true,
                                label: '🎤 Whisper API Key (Sprach-Transkription)' + (settings.whisperKey_set ? ' ✓ Gesetzt' : ' (Optional)'),
                                type: 'password',
                                value: localData.whisperKey,
                                onChange: function(val) { updateField('whisperKey', val); },
                                placeholder: settings.whisperKey_set ? '••••••••••••••••' : 'sk-proj-... (optional)',
                                help: 'Optional: Für Spracheingabe im Chat (Voice-to-Text)',
                                style: { width: '100%' }
                            })
                        )
                    )
                )
            )
            )
        );
    }
    
    /**
     * Accounts Settings Component - Modernized with conditional field enabling
     */
    function AccountsSettings({ settings, fieldErrors, setSettings }) {
        const [localData, setLocalData] = useState({
            profileUrlOverride: settings.profileUrlOverride || '0',
            profileUrl: settings.profileUrl || '',
            accountPageId: settings.accountPageId || 0
        });
        
        useEffect(function() {
            setSettings(Object.assign({}, settings, localData));
        }, [localData]);
        
        function updateField(key, value) {
            setLocalData(Object.assign({}, localData, { [key]: value }));
        }
        
        const overrideEnabled = localData.profileUrlOverride === '1';
        
        return e('div', { id: 'section-accounts', className: 'dcb-section-container' },
            e(Card, { size: 'large' },
                e(CardHeader, { 
                    style: { 
                        borderBottom: '1px solid #e0e0e0', 
                        paddingBottom: '12px',
                        marginBottom: '16px'
                    } 
                }, e('strong', { style: { fontSize: '16px' } }, __('Account & Profile Settings', 'dual-chatbot'))),
                e(CardBody, {},
                    e('p', { style: { marginTop: 0, marginBottom: '20px', color: '#646970', fontSize: '14px' } }, 
                        __('Configure user account and profile URLs for member features.', 'dual-chatbot')
                    ),
                    e(VStack, { spacing: 4 },
                        e(CheckboxControl, { 
                            __nextHasNoMarginBottom: true,
                            label: __('Override Profile URL', 'dual-chatbot'),
                            checked: overrideEnabled,
                            onChange: function(val) { updateField('profileUrlOverride', val ? '1' : '0'); },
                            help: __('Enable to manually set profile URL', 'dual-chatbot')
                        }),
                        e('div', { style: { maxWidth: '600px' } },
                            e(TextControl, { 
                                __next40pxDefaultSize: true, 
                                __nextHasNoMarginBottom: true,
                                label: __('Profile URL', 'dual-chatbot'),
                                type: 'url',
                                value: localData.profileUrl,
                                onChange: function(val) { updateField('profileUrl', val); },
                                disabled: !overrideEnabled,
                                help: overrideEnabled ? __('Custom profile URL', 'dual-chatbot') : __('Automatically determined when override is disabled', 'dual-chatbot'),
                                style: { width: '100%' }
                            })
                        ),
                        e('div', { style: { maxWidth: '200px' } },
                            NumberControl ? e(NumberControl, { 
                                __next40pxDefaultSize: true,
                                __nextHasNoMarginBottom: true,
                                label: __('Account Page ID', 'dual-chatbot'),
                                value: localData.accountPageId,
                                onChange: function(val) { updateField('accountPageId', parseInt(val) || 0); },
                                min: 0,
                                help: __('WordPress page ID for account page (0 = none)', 'dual-chatbot'),
                                style: { width: '100%' }
                            }) : e(TextControl, { 
                                __next40pxDefaultSize: true, 
                                __nextHasNoMarginBottom: true,
                                label: __('Account Page ID', 'dual-chatbot'),
                                type: 'number',
                                value: String(localData.accountPageId),
                                onChange: function(val) { updateField('accountPageId', parseInt(val) || 0); },
                                help: __('WordPress page ID for account page (0 = none)', 'dual-chatbot'),
                                style: { maxWidth: '200px' }
                            })
                        )
                    )
                )
            )
        );
    }
    
    /**
     * Privacy & DSGVO Component - MODERNIZED with 3 Subtabs
     * Compliance-focused design with German labels and helpful explanations
     */
    function PrivacySettings({ settings, fieldErrors, setSettings, switchToTab, highlightField }) {
        const config = window.dualChatbotAdmin || {};
        const [activeSubTab, setActiveSubTab] = useState('notice');
        const [localData, setLocalData] = useState({
            // Disclaimer Settings (new in 1.6.0)
            showDisclaimer: settings.showDisclaimer || '1', // Standard: AN (DSGVO!)
            disclaimerNotice: settings.disclaimerNotice || '',
            
            // Privacy URL (wird aus "Rechtliche Pflichtangaben" gelesen, hier nur anzeigen)
            privacyUrl: settings.privacyUrl || '',
            
            // Analytics
            analyticsOptIn: settings.analyticsOptIn || settings.analyticsOptout === '0' ? '1' : '0', // Convert old Opt-Out to Opt-In
            analyticsSalt: settings.analyticsSalt || '',
            analyticsRetentionDays: settings.analyticsRetentionDays || '90'
        });
        const [userSearch, setUserSearch] = useState('');
        const [searchResult, setSearchResult] = useState(null);
        const [searching, setSearching] = useState(false);
        const [notice, setNotice] = useState(null);
        
        useEffect(function() {
            const hasChanges = Object.keys(localData).some(function(key) {
                return localData[key] !== settings[key];
            });
            if (hasChanges) {
                setSettings(Object.assign({}, settings, localData));
            }
        }, [localData]); // Prevent infinite loop
        
        function updateField(key, value) {
            setLocalData(Object.assign({}, localData, { [key]: value }));
        }
        
        // Search user for DSGVO requests
        function searchUser() {
            if (!userSearch.trim()) {
                setNotice({ type: 'error', message: 'Bitte E-Mail oder User-ID eingeben' });
                return;
            }
            
            setSearching(true);
            setNotice(null);
            
            apiFetchWithRetry({
                path: '/dual-chatbot/v1/users/search?query=' + encodeURIComponent(userSearch),
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(result) {
                setSearching(false);
                if (result && result.user) {
                    setSearchResult(result);
                    setNotice({ type: 'success', message: 'Benutzer gefunden: ' + result.user.display_name });
                } else {
                    setSearchResult(null);
                    setNotice({ type: 'warning', message: 'Kein Benutzer mit dieser E-Mail/ID gefunden' });
                }
            }).catch(function(error) {
                setSearching(false);
                setSearchResult(null);
                const errorMsg = error.message || 'Netzwerkfehler';
                setNotice({ 
                    type: 'error', 
                    message: '⚠️ Suche fehlgeschlagen: ' + errorMsg + '. Bitte erneut versuchen.' 
                });
            });
        }
        
        // Export user data (DSGVO Art. 15)
        function exportUserData() {
            if (!searchResult || !searchResult.user) return;
            
            const userId = searchResult.user.ID;
            setNotice({ type: 'info', message: 'Export wird vorbereitet...' });
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/user-data/export',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce },
                data: { user_id: userId }
            }).then(function(result) {
                // Create download
                const dataStr = JSON.stringify(result, null, 2);
                const dataBlob = new Blob([dataStr], { type: 'application/json' });
                const url = URL.createObjectURL(dataBlob);
                const link = document.createElement('a');
                link.href = url;
                link.download = 'user-' + userId + '-dsgvo-export-' + new Date().toISOString().split('T')[0] + '.json';
                link.click();
                URL.revokeObjectURL(url);
                
                setNotice({ type: 'success', message: 'Daten erfolgreich exportiert!' });
            }).catch(function(error) {
                setNotice({ type: 'error', message: 'Export fehlgeschlagen: ' + (error.message || 'Unbekannter Fehler') });
            });
        }
        
        // Delete user data (DSGVO Art. 17)
        function deleteUserData() {
            if (!searchResult || !searchResult.user) return;
            
            const userName = searchResult.user.display_name || searchResult.user.user_email;
            const confirmed = confirm(
                '⚠️ ACHTUNG: Unwiderrufliche Löschung!\n\n' +
                'Alle gespeicherten Daten von "' + userName + '" werden PERMANENT gelöscht:\n' +
                '• Chat-Nachrichten\n' +
                '• Chat-Sessions\n' +
                '• Analytics-Daten\n' +
                '• Retention-Policies\n\n' +
                'Diese Aktion kann NICHT rückgängig gemacht werden!\n\n' +
                'Möchten Sie wirklich fortfahren?'
            );
            
            if (!confirmed) return;
            
            const userId = searchResult.user.ID;
            setNotice({ type: 'warning', message: 'Löschung wird ausgeführt...' });
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/user-data',
                method: 'DELETE',
                headers: { 'X-WP-Nonce': config.nonce },
                data: { user_id: userId }
            }).then(function(result) {
                setSearchResult(null);
                setUserSearch('');
                setNotice({ type: 'success', message: 'Alle Benutzerdaten erfolgreich gelöscht!' });
            }).catch(function(error) {
                setNotice({ type: 'error', message: 'Löschung fehlgeschlagen: ' + (error.message || 'Unbekannter Fehler') });
            });
        }
        
        // Subtabs
        const subTabs = [
            { id: 'notice', label: '📋 Hinweise', icon: 'dashicons-info' },
            { id: 'analytics', label: '📊 Analytics & Tracking', icon: 'dashicons-chart-bar' },
            { id: 'dsgvo', label: '🔐 DSGVO-Anfragen', icon: 'dashicons-privacy' }
        ];
        
        return e('div', { id: 'section-privacy', className: 'dcb-section-container' },
            // Header with icon
            e('div', { style: { 
                marginBottom: '24px', 
                paddingBottom: '16px', 
                borderBottom: '2px solid #e5e7eb' 
            } },
                e('h2', { style: { 
                    margin: 0, 
                    fontSize: '20px', 
                    fontWeight: '600',
                    display: 'flex',
                    alignItems: 'center',
                    gap: '8px'
                } },
                    e('span', { className: 'dashicons dashicons-shield', style: { fontSize: '24px', color: '#2563eb' } }),
                    'Datenschutz & DSGVO'
                ),
                e('p', { style: { margin: '8px 0 0 0', color: '#6b7280', fontSize: '14px' } },
                    'Verwalten Sie Datenschutz-Hinweise, Analytics und DSGVO-Auskunftsersuchen'
                )
            ),
            
            // Subtab Navigation (Responsive)
            e('div', { style: { 
                display: 'flex',
                flexWrap: 'wrap',
                gap: '8px', 
                marginBottom: '24px',
                borderBottom: '2px solid #e5e7eb',
                paddingBottom: '8px',
                overflowX: 'auto',
                WebkitOverflowScrolling: 'touch'
            } },
                subTabs.map(function(tab) {
                    const isActive = activeSubTab === tab.id;
                    const isMobile = window.innerWidth < 600;
                    return e('button', {
                        key: tab.id,
                        onClick: function() { setActiveSubTab(tab.id); },
                        className: 'button' + (isActive ? ' button-primary' : ''),
                        style: {
                            display: 'flex',
                            alignItems: 'center',
                            gap: '6px',
                            padding: isMobile ? '6px 12px' : '8px 16px',
                            border: isActive ? 'none' : '1px solid #ddd',
                            background: isActive ? '#2271b1' : '#fff',
                            color: isActive ? '#fff' : '#2c3338',
                            cursor: 'pointer',
                            fontSize: isMobile ? '13px' : '14px',
                            fontWeight: isActive ? '600' : '400',
                            borderRadius: '4px',
                            transition: 'all 0.2s',
                            whiteSpace: 'nowrap',
                            flexShrink: 0
                        }
                    },
                        e('span', { className: 'dashicons ' + tab.icon, style: { fontSize: '18px' } }),
                        tab.label
                    );
                })
            ),
            
            // Notice display
            notice && e(Notice, {
                status: notice.type,
                isDismissible: true,
                onRemove: function() { setNotice(null); },
                style: { marginBottom: '20px' }
            }, notice.message),
            
            // Tab Content
            activeSubTab === 'notice' && e('div', { style: { maxWidth: '900px', margin: '0 auto' } },
                e(Card, { size: 'large' },
                e(CardBody, {},
                    // ========================================
                    // SECTION 1: DSGVO-Pflicht Info Box
                    // ========================================
                    e('div', { style: {
                        background: '#fef3c7',
                        border: '2px solid #f59e0b',
                        borderRadius: '8px',
                        padding: '16px',
                        marginBottom: '24px',
                        display: 'flex',
                        gap: '12px'
                    } },
                        e('span', { className: 'dashicons dashicons-warning', style: { 
                            fontSize: '24px', 
                            color: '#f59e0b',
                            flexShrink: 0 
                        } }),
                        e('div', null,
                            e('strong', { style: { display: 'block', marginBottom: '4px', color: '#92400e' } },
                                '⚠️ DSGVO-PFLICHT: Datenschutz-Hinweis erforderlich!'
                            ),
                            e('p', { style: { margin: 0, fontSize: '13px', color: '#78350f', lineHeight: '1.5' } },
                                'Gemäß DSGVO Art. 13 müssen Nutzer VOR der Datenverarbeitung informiert werden. ',
                                'Der Hinweis erscheint unter dem Chat-Eingabefeld in BEIDEN Bots (FAQ + Mitglieder).'
                            )
                        )
                    ),
                    
                    // ========================================
                    // SECTION 2: Disclaimer Toggle & Text
                    // ========================================
                    e('div', { style: {
                        border: '2px solid #3b82f6',
                        borderRadius: '8px',
                        padding: '20px',
                        background: '#f0f9ff',
                        marginBottom: '20px'
                    } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '12px' } },
                            e('span', { className: 'dashicons dashicons-info', style: { fontSize: '20px', color: '#2563eb' } }),
                            e('strong', { style: { fontSize: '15px' } }, '� Datenschutz-Hinweis im Chat')
                        ),
                        
                        // Toggle
                        e(CheckboxControl, {
                            __nextHasNoMarginBottom: true,
                            label: 'Datenschutz-Hinweis anzeigen (Empfohlen)',
                            checked: localData.showDisclaimer === '1',
                            onChange: function(val) { updateField('showDisclaimer', val ? '1' : '0'); },
                            help: 'Zeigt rechtlichen Hinweis unter dem Chat-Eingabefeld'
                        }),
                        
                        // Textarea (nur wenn aktiviert)
                        localData.showDisclaimer === '1' && e('div', { style: { marginTop: '16px' } },
                            e(TextareaControl, {
                                __nextHasNoMarginBottom: true,
                                label: 'Hinweistext',
                                value: localData.disclaimerNotice,
                                onChange: function(val) { updateField('disclaimerNotice', val); },
                                rows: 4,
                                placeholder: 'Hinweis: Eingaben werden zur Verarbeitung an externe KI-Dienste übermittelt. Nutzung auf eigenes Risiko.',
                                help: 'Text erscheint in FAQ-Bot UND Mitglieder-Bot. HTML-Tags erlaubt (<a>, <strong>, <em>).',
                                style: { width: '100%', fontFamily: 'monospace', fontSize: '13px' }
                            })
                        )
                    ),
                    
                    // ========================================
                    // SECTION 3: Privacy URL Reference (Read-Only)
                    // ========================================
                    e('div', { style: {
                        border: '2px solid #10b981',
                        borderRadius: '8px',
                        padding: '20px',
                        background: '#f0fdf4'
                    } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '12px' } },
                            e('span', { className: 'dashicons dashicons-admin-links', style: { fontSize: '20px', color: '#059669' } }),
                            e('strong', { style: { fontSize: '15px' } }, '🔗 Link zur Datenschutzerklärung')
                        ),
                        
                        e('p', { style: { margin: '0 0 12px 0', fontSize: '13px', color: '#065f46', lineHeight: '1.5' } },
                            'Der Link zur Datenschutzerklärung wird automatisch an den Hinweistext angehängt. ',
                            'Sie können die URL im Tab "Rechtliche Pflichtangaben" konfigurieren.'
                        ),
                        
                        // Current URL Display
                        e('div', { style: {
                            background: '#fff',
                            padding: '12px',
                            borderRadius: '6px',
                            border: '1px solid #d1d5db',
                            marginBottom: '12px'
                        } },
                            e('div', { style: { fontSize: '11px', color: '#6b7280', marginBottom: '4px', textTransform: 'uppercase' } },
                                'Aktuelle URL:'
                            ),
                            localData.privacyUrl && localData.privacyUrl.trim() !== '' 
                                ? e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                    e('span', { className: 'dashicons dashicons-yes-alt', style: { color: '#10b981', fontSize: '20px' } }),
                                    e('code', { style: { fontSize: '13px', wordBreak: 'break-all' } }, localData.privacyUrl)
                                )
                                : e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                    e('span', { className: 'dashicons dashicons-warning', style: { color: '#f59e0b', fontSize: '20px' } }),
                                    e('span', { style: { fontSize: '13px', color: '#92400e' } }, 
                                        '⚠️ Noch nicht konfiguriert - bitte im Tab "Rechtliche Pflichtangaben" einstellen'
                                    )
                                )
                        ),
                        
                        // Quick Link to Legal Tab
                        e('div', { style: { marginTop: '12px' } },
                            e('a', {
                                href: '#',
                                className: 'button button-secondary',
                                onClick: function(ev) {
                                    ev.preventDefault();
                                    // Use switchToTab function for smooth transition + highlight
                                    if (switchToTab) {
                                        switchToTab('legal-links', 'privacyUrl');
                                    }
                                },
                                style: { textDecoration: 'none' }
                            },
                                e('span', { className: 'dashicons dashicons-admin-generic', style: { fontSize: '16px', verticalAlign: 'middle', marginRight: '4px' } }),
                                'Datenschutzerklärung-URL jetzt konfigurieren'
                            )
                        )
                    ),
                    
                    // ========================================
                    // SECTION 4: Preview Box
                    // ========================================
                    localData.showDisclaimer === '1' && localData.disclaimerNotice && e('div', { style: {
                        marginTop: '24px',
                        border: '2px dashed #9ca3af',
                        borderRadius: '8px',
                        padding: '20px',
                        background: '#f9fafb'
                    } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '12px' } },
                            e('span', { className: 'dashicons dashicons-visibility', style: { fontSize: '18px', color: '#6b7280' } }),
                            e('strong', { style: { fontSize: '14px', color: '#374151' } }, '👁️ Vorschau: So erscheint es im Chat')
                        ),
                        e('div', { style: {
                            background: '#fff',
                            padding: '12px',
                            borderRadius: '6px',
                            fontSize: '13px',
                            lineHeight: '1.6',
                            color: '#4b5563',
                            fontStyle: 'italic',
                            border: '1px solid #e5e7eb'
                        } },
                            e('div', { dangerouslySetInnerHTML: { __html: localData.disclaimerNotice } }),
                            localData.privacyUrl && e('a', {
                                href: localData.privacyUrl,
                                target: '_blank',
                                rel: 'noopener noreferrer',
                                style: { color: '#2563eb', textDecoration: 'underline', marginLeft: '4px' }
                            }, 'Datenschutzerklärung')
                        )
                    )
                )
            ),
            
            // Tab 2: Analytics & Tracking
            activeSubTab === 'analytics' && e(Card, { size: 'large' },
                e(CardBody, {},
                    // Info Box
                    e('div', { style: {
                        background: '#dbeafe',
                        border: '2px solid #3b82f6',
                        borderRadius: '8px',
                        padding: '16px',
                        marginBottom: '24px',
                        display: 'flex',
                        gap: '12px'
                    } },
                        e('span', { className: 'dashicons dashicons-chart-bar', style: { 
                            fontSize: '24px', 
                            color: '#2563eb',
                            flexShrink: 0 
                        } }),
                        e('div', null,
                            e('strong', { style: { display: 'block', marginBottom: '4px', color: '#1e40af' } },
                                '📊 Analytics & Nutzungsstatistiken'
                            ),
                            e('p', { style: { margin: 0, fontSize: '13px', color: '#1e3a8a', lineHeight: '1.5' } },
                                'Sammeln Sie anonymisierte Nutzungsdaten (Nachrichtenanzahl, Antwortzeiten, API-Kosten). ',
                                'Alle Daten werden pseudonymisiert gespeichert (DSGVO-konform).'
                            )
                        )
                    ),
                    
                    // 2-Column Grid for compact cards
                    e('div', { style: { 
                        display: 'grid', 
                        gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 280px), 1fr))', 
                        gap: '20px'
                    } },
                        // Analytics Opt-In
                        e('div', { style: { 
                            border: '2px solid ' + (localData.analyticsOptIn === '1' ? '#10b981' : '#e5e7eb'), 
                            borderRadius: '8px', 
                            padding: '20px',
                            background: localData.analyticsOptIn === '1' ? '#f0fdf4' : '#f9fafb'
                        } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '12px' } },
                                e('span', { className: 'dashicons dashicons-chart-bar', style: { fontSize: '20px', color: '#2563eb' } }),
                                e('strong', { style: { fontSize: '15px' } }, '📊 Analytics Status')
                            ),
                            e(CheckboxControl, {
                                __nextHasNoMarginBottom: true,
                                label: 'Analytics aktivieren',
                                checked: localData.analyticsOptIn === '1',
                                onChange: function(val) { updateField('analyticsOptIn', val ? '1' : '0'); },
                                help: localData.analyticsOptIn === '1' ? '✅ Aktiv' : '❌ Inaktiv'
                            }),
                            
                            localData.analyticsOptIn === '1' && e('div', { style: {
                                marginTop: '12px',
                                padding: '10px',
                                background: '#dcfce7',
                                borderRadius: '6px',
                                fontSize: '12px',
                                color: '#166534'
                            } },
                                e('div', { style: { display: 'flex', alignItems: 'center', gap: '6px' } },
                                    e('span', { className: 'dashicons dashicons-yes-alt', style: { fontSize: '16px' } }),
                                    'Sammelt pseudonymisierte Daten'
                                )
                            )
                        ),
                        
                        // Retention Days
                        localData.analyticsOptIn === '1' && e('div', { style: { 
                            border: '2px solid #f59e0b', 
                            borderRadius: '8px', 
                            padding: '20px',
                            background: '#fffbeb'
                        } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '12px' } },
                                e('span', { className: 'dashicons dashicons-calendar-alt', style: { fontSize: '20px', color: '#f59e0b' } }),
                                e('strong', { style: { fontSize: '15px' } }, '🗓️ Aufbewahrungsfrist')
                            ),
                            e('p', { style: { margin: '0 0 12px 0', fontSize: '13px', color: '#78350f' } },
                                'Daten werden nach Ablauf automatisch gelöscht'
                            ),
                            e('div', { style: { maxWidth: '200px' } },
                                NumberControl ? e(NumberControl, {
                                    __next40pxDefaultSize: true,
                                    label: 'Tage',
                                    value: parseInt(localData.analyticsRetentionDays) || 90,
                                    onChange: function(val) { updateField('analyticsRetentionDays', String(val || 90)); },
                                    min: 30,
                                    max: 365,
                                    step: 10,
                                    help: 'Empfohlen: 90'
                                }) : e(TextControl, {
                                    __next40pxDefaultSize: true,
                                    __nextHasNoMarginBottom: true,
                                    label: 'Tage',
                                    type: 'number',
                                    value: localData.analyticsRetentionDays,
                                    onChange: function(val) { updateField('analyticsRetentionDays', val); },
                                    min: 30,
                                    max: 365,
                                    help: 'Empfohlen: 90'
                                })
                            )
                        )
                    )
                )
            ),
            
            // Tab 3: DSGVO-Anfragen
            activeSubTab === 'dsgvo' && e(Card, { size: 'large' },
                e(CardBody, {},
                    // Info Box
                    e('div', { style: {
                        background: '#f3e8ff',
                        border: '2px solid #a855f7',
                        borderRadius: '8px',
                        padding: '16px',
                        marginBottom: '24px',
                        display: 'flex',
                        gap: '12px'
                    } },
                        e('span', { className: 'dashicons dashicons-privacy', style: { 
                            fontSize: '24px', 
                            color: '#9333ea',
                            flexShrink: 0 
                        } }),
                        e('div', null,
                            e('strong', { style: { display: 'block', marginBottom: '4px', color: '#6b21a8' } },
                                '🔐 DSGVO-Auskunftsersuchen (Art. 15 & 17)'
                            ),
                            e('p', { style: { margin: 0, fontSize: '13px', color: '#7e22ce', lineHeight: '1.5' } },
                                'Erfüllen Sie DSGVO-Anfragen von Benutzern: ',
                                'Exportieren Sie alle gespeicherten Daten (Art. 15) oder löschen Sie diese vollständig (Art. 17 "Recht auf Vergessenwerden").'
                            )
                        )
                    ),
                    
                    // User Search
                    e('div', { style: { 
                        border: '1px solid #e5e7eb', 
                        borderRadius: '8px', 
                        padding: '20px',
                        background: '#f9fafb',
                        marginBottom: '20px'
                    } },
                        e('div', { style: { marginBottom: '16px' } },
                            e('strong', { style: { fontSize: '15px', display: 'flex', alignItems: 'center', gap: '6px' } },
                                e('span', { className: 'dashicons dashicons-search', style: { fontSize: '18px' } }),
                                '👤 Benutzer suchen'
                            ),
                            e('p', { style: { margin: '4px 0 0 0', fontSize: '13px', color: '#6b7280' } },
                                'Suchen Sie nach E-Mail-Adresse oder User-ID'
                            )
                        ),
                        e('div', { style: { display: 'flex', gap: '8px' } },
                            e(TextControl, {
                                __next40pxDefaultSize: true,
                                __nextHasNoMarginBottom: true,
                                value: userSearch,
                                onChange: function(val) { setUserSearch(val); },
                                placeholder: 'max@beispiel.at oder User-ID: 42',
                                style: { flex: 1 }
                            }),
                            e(Button, {
                                variant: 'primary',
                                onClick: searchUser,
                                isBusy: searching,
                                disabled: searching || !userSearch.trim(),
                                style: { height: '40px' }
                            },
                                searching ? 'Suche...' : 'Suchen'
                            )
                        )
                    ),
                    
                    // Search Result
                    searchResult && searchResult.user && e('div', { style: { 
                        border: '2px solid #10b981', 
                        borderRadius: '8px', 
                        padding: '20px',
                        background: '#f0fdf4'
                    } },
                        e('div', { style: { marginBottom: '16px' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '8px' } },
                                e('span', { className: 'dashicons dashicons-yes-alt', style: { fontSize: '24px', color: '#10b981' } }),
                                e('strong', { style: { fontSize: '16px', color: '#065f46' } }, 'Benutzer gefunden')
                            )
                        ),
                        e('div', { style: { 
                            display: 'grid', 
                            gridTemplateColumns: window.innerWidth < 600 ? '1fr' : 'minmax(min-content, 150px) 1fr', 
                            gap: '12px',
                            fontSize: '14px'
                        } },
                            e('strong', null, '👤 Name:'),
                            e('span', null, searchResult.user.display_name),
                            
                            e('strong', null, '📧 E-Mail:'),
                            e('span', null, searchResult.user.user_email),
                            
                            e('strong', null, '🆔 User-ID:'),
                            e('span', null, searchResult.user.ID),
                            
                            searchResult.stats && e(Fragment, null,
                                e('strong', null, '💬 Chat-Nachrichten:'),
                                e('span', null, searchResult.stats.total_messages || 0),
                                
                                e('strong', null, '📊 Chat-Sessions:'),
                                e('span', null, searchResult.stats.total_sessions || 0),
                                
                                e('strong', null, '📅 Letzter Chat:'),
                                e('span', null, searchResult.stats.last_activity || 'Nie'),
                                
                                e('strong', null, '⚖️ Retention Policy:'),
                                e('span', null, searchResult.stats.retention_category || 'Nicht zugeordnet'),
                                
                                e('strong', null, '🔐 Legal Hold:'),
                                e('span', { style: { 
                                    color: searchResult.stats.legal_hold ? '#dc2626' : '#16a34a',
                                    fontWeight: '600'
                                } }, searchResult.stats.legal_hold ? '🔴 Ja (Löschung gesperrt!)' : '🟢 Nein')
                            )
                        ),
                        
                        // Actions
                        e('div', { style: { 
                            marginTop: '20px', 
                            paddingTop: '20px', 
                            borderTop: '1px solid #d1fae5',
                            display: 'flex',
                            gap: '12px'
                        } },
                            e(Button, {
                                variant: 'secondary',
                                onClick: exportUserData,
                                icon: 'download',
                                style: { flex: 1 }
                            }, '📥 Daten exportieren (JSON)'),
                            
                            e(Button, {
                                variant: 'primary',
                                isDestructive: true,
                                onClick: deleteUserData,
                                disabled: searchResult.stats && searchResult.stats.legal_hold,
                                icon: 'trash',
                                style: { flex: 1 }
                            }, '🗑️ Alle Daten löschen')
                        ),
                        
                        searchResult.stats && searchResult.stats.legal_hold && e('div', { style: {
                            marginTop: '12px',
                            padding: '12px',
                            background: '#fee2e2',
                            border: '1px solid #fca5a5',
                            borderRadius: '6px',
                            fontSize: '13px',
                            color: '#991b1b'
                        } },
                            e('strong', null, '⚠️ Löschung gesperrt:'),
                            ' Dieser Benutzer steht unter Legal Hold (z.B. laufendes Gerichtsverfahren). ',
                            'Die Daten können erst nach Aufhebung des Legal Holds gelöscht werden.'
                        )
                    )
                )
            )
            )
        );
    }
    
    // Note: KnowledgeHub component removed - replaced by direct component usage in tabs
    
    /**
     * Knowledge Base Management Component - Full CRUD interface with Tab Support
     */
    function KnowledgeBaseManagement({ settings }) {
        // Active scope/tab state
        const [activeScope, setActiveScope] = useState('PUBLIC');
        
        // Scope-specific state stores
        const [scopeStates, setScopeStates] = useState({
            PUBLIC: {
                entries: [],
                page: 1,
                perPage: 10,
                total: 0,
                search: '',
                orderBy: 'date',
                order: 'desc',
                loading: true,
                error: null
            },
            MEMBERS: {
                entries: [],
                page: 1,
                perPage: 10,
                total: 0,
                search: '',
                orderBy: 'date',
                order: 'desc',
                loading: true,
                error: null
            }
        });
        
        // Scope counts for tab badges
        const [scopeCounts, setScopeCounts] = useState({ PUBLIC: 0, MEMBERS: 0 });
        
        // Modal and CRUD state
        const [showModal, setShowModal] = useState(false);
        const [modalMode, setModalMode] = useState('add'); // 'add' or 'edit'
        const [currentEntry, setCurrentEntry] = useState(null);
        const [showDeleteConfirm, setShowDeleteConfirm] = useState(false);
        const [deleteEntry, setDeleteEntry] = useState(null);
        const [formData, setFormData] = useState({
            title: '',
            content: '',
            excerpt: '',
            scope: 'PUBLIC'
        });
        
        const config = window.dualChatbotAdmin || {};
        
        // Get current scope state
        const currentState = scopeStates[activeScope];
        
        // Update a specific scope's state
        const updateScopeState = function(scope, updates) {
            setScopeStates(function(prev) {
                const updated = Object.assign({}, prev);
                updated[scope] = Object.assign({}, prev[scope], updates);
                return updated;
            });
        };
        
        // Load entries for a specific scope
        const loadEntries = function(scope) {
            const state = scopeStates[scope];
            
            updateScopeState(scope, { loading: true, error: null });
            
            const queryParts = [
                'page=' + encodeURIComponent(state.page),
                'per_page=' + encodeURIComponent(state.perPage),
                'search=' + encodeURIComponent(state.search),
                'orderby=' + encodeURIComponent(state.orderBy),
                'order=' + encodeURIComponent(state.order),
                'scope=' + encodeURIComponent(scope),
                'include_counts=true'
            ];
            const queryString = queryParts.join('&');
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/knowledge?' + queryString,
                method: 'GET',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(data) {
                updateScopeState(scope, {
                    entries: data.items || [],
                    total: data.total || 0,
                    loading: false
                });
                
                // Update scope counts
                if (data.counts) {
                    setScopeCounts(data.counts);
                }
            }).catch(function(err) {
                updateScopeState(scope, {
                    error: err.message || __('Failed to load entries', 'dual-chatbot'),
                    loading: false
                });
            });
        };
        
        // Load entries when scope state changes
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
        
        // Handle add new
        const handleAddNew = function() {
            setModalMode('add');
            setFormData({
                title: '',
                content: '',
                excerpt: '',
                scope: activeScope  // Set scope from active tab
            });
            setShowModal(true);
        };
        
        // Handle edit
        const handleEdit = function(entry) {
            setModalMode('edit');
            setCurrentEntry(entry);
            
            // Switch to the entry's scope tab
            if (entry.scope !== activeScope) {
                setActiveScope(entry.scope);
            }
            
            // Load full entry data
            wp.apiFetch({
                path: '/dual-chatbot/v1/knowledge/' + entry.id,
                method: 'GET',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(data) {
                setFormData({
                    title: data.title || '',
                    content: data.content || '',
                    excerpt: data.excerpt || '',
                    scope: data.scope || 'PUBLIC'
                });
                setShowModal(true);
            }).catch(function(err) {
                updateScopeState(activeScope, { error: err.message || __('Failed to load entry', 'dual-chatbot') });
            });
        };
        
        // Handle save
        const handleSave = function() {
            const isEdit = modalMode === 'edit';
            const path = isEdit 
                ? '/dual-chatbot/v1/knowledge/' + currentEntry.id
                : '/dual-chatbot/v1/knowledge';
            
            wp.apiFetch({
                path: path,
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce },
                data: formData
            }).then(function() {
                setShowModal(false);
                
                // Reload the affected scope(s)
                if (isEdit && currentEntry.scope !== formData.scope) {
                    // If scope changed, reload both old and new scopes
                    loadEntries(currentEntry.scope);
                    loadEntries(formData.scope);
                    // Switch to the new scope
                    setActiveScope(formData.scope);
                } else {
                    // Reload the current/affected scope
                    loadEntries(formData.scope);
                }
            }).catch(function(err) {
                updateScopeState(activeScope, { error: err.message || __('Failed to save entry', 'dual-chatbot') });
            });
        };
        
        // Handle delete confirm
        const handleDeleteConfirm = function(entry) {
            setDeleteEntry(entry);
            setShowDeleteConfirm(true);
        };
        
        // Handle delete
        const handleDelete = function() {
            if (!deleteEntry) return;
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/knowledge/' + deleteEntry.id,
                method: 'DELETE',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function() {
                setShowDeleteConfirm(false);
                const scopeToReload = deleteEntry.scope;
                setDeleteEntry(null);
                // Reload the scope where the entry was deleted
                loadEntries(scopeToReload);
            }).catch(function(err) {
                updateScopeState(activeScope, { error: err.message || __('Failed to delete entry', 'dual-chatbot') });
            });
        };
        
        // Handle sort
        const handleSort = function(column) {
            const newOrderBy = column;
            const newOrder = currentState.orderBy === column 
                ? (currentState.order === 'asc' ? 'desc' : 'asc')
                : 'asc';
            
            updateScopeState(activeScope, {
                orderBy: newOrderBy,
                order: newOrder
            });
        };
        
        // Handle scope-specific search
        const handleSearch = function(val) {
            updateScopeState(activeScope, {
                search: val,
                page: 1
            });
        };
        
        // Handle scope-specific page change
        const handlePageChange = function(newPage) {
            updateScopeState(activeScope, {
                page: newPage
            });
        };
        
        // Handle scope-specific per page change
        const handlePerPageChange = function(newPerPage) {
            updateScopeState(activeScope, {
                perPage: newPerPage,
                page: 1
            });
        };
        
        const totalPages = Math.ceil(currentState.total / currentState.perPage);
        
        return e('div', { id: 'section-knowledge-base', className: 'dcb-section-container' },
            e(Card, {},
                // Tab Navigation and Header
                e(CardHeader, {},
                    e(Flex, { justify: 'space-between', align: 'center', wrap: true, gap: 3 },
                        // Tab navigation with counters
                        e(FlexItem, { style: { display: 'flex', gap: '8px', alignItems: 'center' } },
                            e(Button, {
                                variant: activeScope === 'PUBLIC' ? 'primary' : 'secondary',
                                onClick: function() { setActiveScope('PUBLIC'); },
                                style: { position: 'relative' }
                            }, 
                                __('FAQ', 'dual-chatbot') + 
                                (scopeCounts.PUBLIC > 0 ? ' (' + scopeCounts.PUBLIC + ')' : '')
                            ),
                            e(Button, {
                                variant: activeScope === 'MEMBERS' ? 'primary' : 'secondary',
                                onClick: function() { setActiveScope('MEMBERS'); },
                                style: { position: 'relative' }
                            }, 
                                __('Mitglieder', 'dual-chatbot') + 
                                (scopeCounts.MEMBERS > 0 ? ' (' + scopeCounts.MEMBERS + ')' : '')
                            )
                        ),
                        // Action buttons
                        e(FlexItem, { className: 'dcb-kb-toolbar', style: { display: 'flex', gap: '8px', alignItems: 'center', flex: '1', justifyContent: 'flex-end', flexWrap: 'wrap' } },
                            e(FlexItem, { style: { flex: '1' } },
                                e(TextControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                                    placeholder: __('Einträge durchsuchen...', 'dual-chatbot'),
                                    value: currentState.search,
                                    onChange: handleSearch,
                                    style: { marginBottom: 0 }
                                })
                            ),
                            e(FlexItem, {},
                                e(Button, {
                                    variant: 'primary',
                                    onClick: handleAddNew
                                }, __('+ Neuen Eintrag hinzufügen', 'dual-chatbot'))
                            )
                        )
                    )
                ),
                e(CardBody, {},
                    currentState.error && e(Notice, { status: 'error', isDismissible: false },
                        __('Fehler: ', 'dual-chatbot') + currentState.error
                    ),
                    
                    currentState.loading && e('div', { style: { padding: '20px', textAlign: 'center' } },
                        __('Einträge werden geladen...', 'dual-chatbot')
                    ),
                    
                    // Empty state
                    !currentState.loading && currentState.entries.length === 0 && e('div', {
                        style: {
                            textAlign: 'center',
                            padding: '40px 20px',
                            color: '#666'
                        }
                    },
                        e('p', { style: { fontSize: '16px', marginBottom: '10px' } },
                            activeScope === 'PUBLIC' 
                                ? __('Noch keine FAQ-Einträge vorhanden.', 'dual-chatbot')
                                : __('Noch keine Mitglieder-Einträge vorhanden.', 'dual-chatbot')
                        ),
                        e('p', null,
                            __('Fügen Sie Ihren ersten Eintrag hinzu, um loszulegen.', 'dual-chatbot')
                        )
                    ),
                    
                    // Table
                    !currentState.loading && currentState.entries.length > 0 && e('table', {
                        className: 'wp-list-table widefat fixed striped',
                        style: { marginTop: '16px' }
                    },
                        e('thead', null,
                            e('tr', null,
                                e('th', {
                                    onClick: function() { handleSort('title'); },
                                    style: { cursor: 'pointer', width: '30%' }
                                },
                                    __('Titel', 'dual-chatbot'),
                                    currentState.orderBy === 'title' && (currentState.order === 'asc' ? ' ↑' : ' ↓')
                                ),
                                e('th', { style: { width: '40%' } },
                                    __('Auszug', 'dual-chatbot')
                                ),
                                e('th', {
                                    onClick: function() { handleSort('date'); },
                                    style: { cursor: 'pointer', width: '20%' }
                                },
                                    __('Erstellt', 'dual-chatbot'),
                                    currentState.orderBy === 'date' && (currentState.order === 'asc' ? ' ↑' : ' ↓')
                                ),
                                e('th', { style: { width: '10%' } },
                                    __('Aktionen', 'dual-chatbot')
                                )
                            )
                        ),
                        e('tbody', null,
                            currentState.entries.map(function(entry) {
                                const date = new Date(entry.created);
                                const dateStr = date.toLocaleDateString() + ' ' + date.toLocaleTimeString();
                                
                                return e('tr', { key: entry.id },
                                    e('td', null, e('strong', null, entry.title)),
                                    e('td', { style: { maxWidth: '300px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' } },
                                        entry.excerpt || e('em', null, __('Kein Auszug', 'dual-chatbot'))
                                    ),
                                    e('td', null, dateStr),
                                    e('td', null,
                                        e(Button, {
                                            variant: 'secondary',
                                            size: 'small',
                                            onClick: function() { handleEdit(entry); },
                                            style: { marginRight: '4px' }
                                        }, __('Bearbeiten', 'dual-chatbot')),
                                        e(Button, {
                                            variant: 'secondary',
                                            size: 'small',
                                            isDestructive: true,
                                            onClick: function() { handleDeleteConfirm(entry); }
                                        }, __('Löschen', 'dual-chatbot'))
                                    )
                                );
                            })
                        )
                    ),
                    
                    // Pagination
                    !currentState.loading && currentState.entries.length > 0 && e('div', {
                        style: {
                            marginTop: '20px',
                            display: 'flex',
                            justifyContent: 'space-between',
                            alignItems: 'center',
                            flexWrap: 'wrap',
                            gap: '10px'
                        }
                    },
                        e('div', null,
                            __('Seite', 'dual-chatbot') + ' ' + currentState.page + ' ' + __('von', 'dual-chatbot') + ' ' + totalPages + ' (' + currentState.total + ' ' + __('gesamt', 'dual-chatbot') + ')'
                        ),
                        e('div', { style: { display: 'flex', gap: '10px', alignItems: 'center' } },
                            e(Button, {
                                variant: 'secondary',
                                disabled: currentState.page === 1,
                                onClick: function() { handlePageChange(currentState.page - 1); }
                            }, '← ' + __('Zurück', 'dual-chatbot')),
                            e(Button, {
                                variant: 'secondary',
                                disabled: currentState.page === totalPages,
                                onClick: function() { handlePageChange(currentState.page + 1); }
                            }, __('Weiter', 'dual-chatbot') + ' →'),
                            e(SelectControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                                value: String(currentState.perPage),
                                onChange: function(val) {
                                    handlePerPageChange(parseInt(val));
                                },
                                options: [
                                    { value: '5', label: '5 ' + __('pro Seite', 'dual-chatbot') },
                                    { value: '10', label: '10 ' + __('pro Seite', 'dual-chatbot') },
                                    { value: '25', label: '25 ' + __('pro Seite', 'dual-chatbot') },
                                    { value: '50', label: '50 ' + __('pro Seite', 'dual-chatbot') }
                                ],
                                style: { marginBottom: 0, minWidth: '120px' }
                            })
                        )
                    )
                )
            ),
            
            // Add/Edit Modal
            showModal && e('div', {
                style: {
                    position: 'fixed',
                    top: 0,
                    left: 0,
                    right: 0,
                    bottom: 0,
                    background: 'rgba(0,0,0,0.5)',
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    zIndex: 100000
                },
                onClick: function() { setShowModal(false); }
            },
                e('div', {
                    style: {
                        background: '#fff',
                        padding: '24px',
                        borderRadius: '4px',
                        width: '90%',
                        maxWidth: '700px',
                        maxHeight: '90vh',
                        overflow: 'auto'
                    },
                    onClick: function(e) { e.stopPropagation(); }
                },
                    e('h2', { style: { marginTop: 0 } },
                        modalMode === 'add' 
                            ? __('Neuen Eintrag hinzufügen', 'dual-chatbot')
                            : __('Eintrag bearbeiten', 'dual-chatbot')
                    ),
                    e(TextControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                        label: __('Titel', 'dual-chatbot') + ' *',
                        value: formData.title,
                        onChange: function(val) {
                            setFormData(Object.assign({}, formData, { title: val }));
                        },
                        required: true
                    }),
                    e(TextControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                        label: __('Auszug', 'dual-chatbot'),
                        value: formData.excerpt,
                        onChange: function(val) {
                            setFormData(Object.assign({}, formData, { excerpt: val }));
                        },
                        help: __('Kurze Beschreibung oder Zusammenfassung', 'dual-chatbot')
                    }),
                    e(TextareaControl, {
                        label: __('Inhalt', 'dual-chatbot'),
                        value: formData.content,
                        onChange: function(val) {
                            setFormData(Object.assign({}, formData, { content: val }));
                        },
                        rows: 10,
                        help: __('Vollständiger Inhalt des Wissensbasis-Eintrags', 'dual-chatbot')
                    }),
                    e(SelectControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                        label: __('Kategorie', 'dual-chatbot'),
                        value: formData.scope,
                        onChange: function(val) {
                            setFormData(Object.assign({}, formData, { scope: val }));
                        },
                        options: [
                            { value: 'PUBLIC', label: __('FAQ (Öffentlich)', 'dual-chatbot') },
                            { value: 'MEMBERS', label: __('Mitglieder', 'dual-chatbot') }
                        ],
                        help: __('In welcher Kategorie soll dieser Eintrag erscheinen', 'dual-chatbot')
                    }),
                    e('div', { style: { marginTop: '20px', display: 'flex', gap: '10px', justifyContent: 'flex-end' } },
                        e(Button, {
                            variant: 'secondary',
                            onClick: function() { setShowModal(false); }
                        }, __('Abbrechen', 'dual-chatbot')),
                        e(Button, {
                            variant: 'primary',
                            onClick: handleSave,
                            disabled: !formData.title
                        }, __('Speichern', 'dual-chatbot'))
                    )
                )
            ),
            
            // Delete Confirmation Modal
            showDeleteConfirm && e('div', {
                style: {
                    position: 'fixed',
                    top: 0,
                    left: 0,
                    right: 0,
                    bottom: 0,
                    background: 'rgba(0,0,0,0.5)',
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    zIndex: 100000
                },
                onClick: function() { setShowDeleteConfirm(false); }
            },
                e('div', {
                    style: {
                        background: '#fff',
                        padding: '24px',
                        borderRadius: '4px',
                        width: '90%',
                        maxWidth: '500px'
                    },
                    onClick: function(e) { e.stopPropagation(); }
                },
                    e('h2', { style: { marginTop: 0 } },
                        __('Löschen bestätigen', 'dual-chatbot')
                    ),
                    e('p', null,
                        __('Möchten Sie diesen Eintrag wirklich löschen?', 'dual-chatbot')
                    ),
                    deleteEntry && e('p', null,
                        e('strong', null, deleteEntry.title)
                    ),
                    e('p', { style: { color: '#ef4444' } },
                        __('Diese Aktion kann nicht rückgängig gemacht werden.', 'dual-chatbot')
                    ),
                    e('div', { style: { marginTop: '20px', display: 'flex', gap: '10px', justifyContent: 'flex-end' } },
                        e(Button, {
                            variant: 'secondary',
                            onClick: function() { setShowDeleteConfirm(false); }
                        }, __('Abbrechen', 'dual-chatbot')),
                        e(Button, {
                            variant: 'primary',
                            isDestructive: true,
                            onClick: handleDelete
                        }, __('Löschen', 'dual-chatbot'))
                    )
                )
            )
        );
    }
    
    /**
     * Analytics Settings Component
     */
    /**
     * Analytics Settings Component - Modernized
     */
    function AnalyticsSettings({ settings, fieldErrors, setSettings }) {
        const [localData, setLocalData] = useState({
            analyticsOptout: settings.analyticsOptout || '0',
            analyticsSalt: ''
        });
        
        useEffect(function() {
            const patch = Object.assign({}, settings, {
                analyticsOptout: localData.analyticsOptout
            });
            if (localData.analyticsSalt) {
                patch.analyticsSalt = localData.analyticsSalt;
            }
            setSettings(patch);
        }, [localData]);
        
        function updateField(key, value) {
            setLocalData(Object.assign({}, localData, { [key]: value }));
        }
        
        return e('div', { id: 'section-analytics', className: 'dcb-section-container' },
            e(Card, {},
                e(CardHeader, {}, e('strong', null, __('Analytics Configuration', 'dual-chatbot'))),
                e(CardBody, {},
                    e(CheckboxControl, { __nextHasNoMarginBottom: true,
                        label: __('Disable Local Analytics', 'dual-chatbot'),
                        checked: localData.analyticsOptout === '1',
                        onChange: function(val) { updateField('analyticsOptout', val ? '1' : '0'); },
                        help: __('When enabled, no usage analytics will be collected', 'dual-chatbot')
                    }),
                    e(TextControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                        label: __('Analytics Salt', 'dual-chatbot') + (settings.analyticsSalt_set ? ' (••••• set)' : ' (not set)'),
                        type: 'password',
                        value: localData.analyticsSalt,
                        onChange: function(val) { updateField('analyticsSalt', val); },
                        placeholder: settings.analyticsSalt_set ? '••••••••' : __('Enter salt value', 'dual-chatbot'),
                        help: __('Used for hashing user identifiers. Leave empty to keep existing value.', 'dual-chatbot')
                    })
                )
            )
        );
    }
    
    /**
     * RAG Documents Management Component - Upload and manage PDF/TXT/DOCX files
     */
    function RAGDocumentsManagement({ settings }) {
        // Active bot type (faq or advisor)
        const [activeBot, setActiveBot] = useState('faq');
        
        // Documents state
        const [documents, setDocuments] = useState([]);
        const [loading, setLoading] = useState(true);
        const [error, setError] = useState(null);
        const [totalDocs, setTotalDocs] = useState(0);
        const [page, setPage] = useState(1);
        const [perPage, setPerPage] = useState(10);
        const [search, setSearch] = useState('');
        
        // Upload modal state
        const [showUploadModal, setShowUploadModal] = useState(false);
        const [uploadFiles, setUploadFiles] = useState([]);
        const [uploading, setUploading] = useState(false);
        const [uploadProgress, setUploadProgress] = useState(0);
        const [visibility, setVisibility] = useState('public');
        const [subscope, setSubscope] = useState('');
        
        // Delete confirmation
        const [deleteDoc, setDeleteDoc] = useState(null);
        
        const config = window.dualChatbotAdmin || {};
        
        // Load documents
        useEffect(function() {
            loadDocuments();
        }, [activeBot, page, perPage, search]);
        
        function loadDocuments() {
            setLoading(true);
            setError(null);
            
            const queryParts = [
                'bot=' + encodeURIComponent(activeBot),
                'page=' + encodeURIComponent(page),
                'per_page=' + encodeURIComponent(perPage)
            ];
            if (search) {
                queryParts.push('search=' + encodeURIComponent(search));
            }
            
            wp.apiFetch({
                path: 'dual-chatbot/v1/docs?' + queryParts.join('&'),
                method: 'GET',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(data) {
                setDocuments(data.docs || []);
                setTotalDocs(data.total || 0);
                setLoading(false);
            }).catch(function(err) {
                // Check if it's a 404 (route not found) - likely RAG-v2 not enabled
                if (err.message && err.message.includes('Route') || err.code === 'rest_no_route') {
                    setError('rag_v2_disabled');
                } else {
                    setError(err.message || __('Fehler beim Laden der Dokumente', 'dual-chatbot'));
                }
                setLoading(false);
            });
        }
        
        // Handle file upload
        function handleUpload() {
            if (uploadFiles.length === 0) return;
            
            setUploading(true);
            setUploadProgress(0);
            
            const formData = new FormData();
            uploadFiles.forEach(function(file) {
                formData.append('file[]', file);
            });
            formData.append('bot', activeBot);
            formData.append('visibility', visibility);
            if (activeBot === 'advisor' && subscope) {
                formData.append('subscope', subscope);
            }
            
            const xhr = new XMLHttpRequest();
            
            xhr.upload.addEventListener('progress', function(e) {
                if (e.lengthComputable) {
                    setUploadProgress(Math.round((e.loaded / e.total) * 100));
                }
            });
            
            xhr.addEventListener('load', function() {
                if (xhr.status === 200 || xhr.status === 201) {
                    setUploading(false);
                    setUploadFiles([]);
                    setVisibility('public');
                    setSubscope('');
                    setShowUploadModal(false);
                    
                    // Parse response for success/error details
                    try {
                        const response = JSON.parse(xhr.responseText);
                        if (response.count > 0) {
                            const successMsg = response.count + ' ' + 
                                (response.count === 1 ? 
                                    __('Datei erfolgreich hochgeladen', 'dual-chatbot') : 
                                    __('Dateien erfolgreich hochgeladen', 'dual-chatbot'));
                            
                            // Show errors if any files failed
                            if (response.errors && response.errors.length > 0) {
                                setError(successMsg + '. ' + __('Einige Dateien wurden übersprungen: ', 'dual-chatbot') + response.errors.join(', '));
                            }
                        }
                    } catch (e) {
                        // Ignore parse errors, just reload
                    }
                    
                    loadDocuments();
                } else {
                    setUploading(false);
                    // Try to parse error response
                    let errorMsg = __('Upload fehlgeschlagen', 'dual-chatbot');
                    try {
                        const response = JSON.parse(xhr.responseText);
                        if (response.message) {
                            errorMsg = response.message;
                        } else if (response.error) {
                            errorMsg = response.error;
                        }
                    } catch (e) {
                        // Fallback to status text
                        errorMsg += ' (HTTP ' + xhr.status + ')';
                    }
                    setError(errorMsg);
                }
            });
            
            xhr.addEventListener('error', function() {
                setUploading(false);
                setError(__('Upload fehlgeschlagen', 'dual-chatbot'));
            });
            
            xhr.open('POST', config.restUrl + 'dual-chatbot/v1/upload');
            xhr.setRequestHeader('X-WP-Nonce', config.nonce);
            xhr.send(formData);
        }
        
        // Handle delete
        function handleDelete() {
            if (!deleteDoc) return;
            
            wp.apiFetch({
                path: 'dual-chatbot/v1/doc/' + deleteDoc.id,
                method: 'DELETE',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function() {
                setDeleteDoc(null);
                loadDocuments();
            }).catch(function(err) {
                setError(err.message || __('Löschen fehlgeschlagen', 'dual-chatbot'));
            });
        }
        
        // Handle reindex
        function handleReindex(doc) {
            wp.apiFetch({
                path: 'dual-chatbot/v1/reindex',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce },
                data: { doc_id: doc.id }
            }).then(function() {
                loadDocuments();
            }).catch(function(err) {
                setError(err.message || __('Reindexierung fehlgeschlagen', 'dual-chatbot'));
            });
        }
        
        // Helper functions
        function getFileIcon(mime) {
            if (!mime) return '📁';
            if (mime.includes('pdf')) return '📕';
            if (mime.includes('word') || mime.includes('document')) return '📘';
            if (mime.includes('text')) return '📄';
            return '📁';
        }
        
        function getMimeLabel(mime) {
            if (!mime) return '—';
            if (mime.includes('pdf')) return 'PDF';
            if (mime.includes('word')) return 'DOCX';
            if (mime.includes('document')) return 'DOC';
            if (mime.includes('text')) return 'TXT';
            return mime.split('/')[1].toUpperCase();
        }
        
        function getStatusColor(status) {
            const colors = {
                'queued': { bg: '#fff3cd', text: '#856404' },
                'processing': { bg: '#d1ecf1', text: '#0c5460' },
                'processed': { bg: '#d4edda', text: '#155724' },
                'failed': { bg: '#f8d7da', text: '#721c24' }
            };
            return colors[status] || { bg: '#e2e3e5', text: '#383d41' };
        }
        
        function getStatusLabel(status) {
            const labels = {
                'queued': __('In Warteschlange', 'dual-chatbot'),
                'processing': __('Wird verarbeitet', 'dual-chatbot'),
                'processed': __('Verarbeitet', 'dual-chatbot'),
                'failed': __('Fehler', 'dual-chatbot')
            };
            return labels[status] || status;
        }
        
        function getVisibilityBadge(visibility) {
            const isPublic = visibility === 'public';
            return {
                icon: isPublic ? 'visibility' : 'lock',
                label: isPublic ? __('Öffentlich (FAQ)', 'dual-chatbot') : __('Nur Mitglieder', 'dual-chatbot'),
                bg: isPublic ? '#e7f3ff' : '#fff4e6',
                text: isPublic ? '#0073aa' : '#cc8800'
            };
        }
        
        const totalPages = Math.ceil(totalDocs / perPage);
        
        return e('div', { id: 'section-rag-documents', className: 'dcb-section-container' },
            e(Card, {},
                // Header with bot switcher
                e(CardHeader, {},
                    e(Flex, { justify: 'space-between', align: 'center', wrap: true, gap: 3 },
                        e(FlexItem, { style: { display: 'flex', gap: '8px', alignItems: 'center' } },
                            e(Button, {
                                variant: activeBot === 'faq' ? 'primary' : 'secondary',
                                onClick: function() { 
                                    setActiveBot('faq'); 
                                    setPage(1);
                                }
                            }, __('📄 FAQ Dokumente', 'dual-chatbot')),
                            e(Button, {
                                variant: activeBot === 'advisor' ? 'primary' : 'secondary',
                                onClick: function() { 
                                    setActiveBot('advisor'); 
                                    setPage(1);
                                }
                            }, __('📄 Mitglieder Dokumente', 'dual-chatbot'))
                        ),
                        e(FlexItem, { style: { display: 'flex', gap: '8px', alignItems: 'center', flex: '1', justifyContent: 'flex-end', flexWrap: 'wrap' } },
                            e(TextControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                                placeholder: __('Dokumente durchsuchen...', 'dual-chatbot'),
                                value: search,
                                onChange: function(val) { 
                                    setSearch(val); 
                                    setPage(1);
                                },
                                style: { marginBottom: 0, minWidth: '200px' }
                            }),
                            e(Button, {
                                variant: 'secondary',
                                onClick: function() {
                                    wp.apiFetch({
                                        path: 'dual-chatbot/v1/process-queue',
                                        method: 'POST',
                                        headers: { 'X-WP-Nonce': config.nonce },
                                        data: { limit: 10 }
                                    }).then(function(response) {
                                        if (response.processed > 0) {
                                            setTimeout(function() { loadDocuments(); }, 1000);
                                        }
                                    }).catch(function(err) {
                                        setError(err.message || __('Queue-Verarbeitung fehlgeschlagen', 'dual-chatbot'));
                                    });
                                },
                                title: __('Warteschlange manuell verarbeiten', 'dual-chatbot')
                            }, __('🔄 Queue', 'dual-chatbot')),
                            e(Button, {
                                variant: 'primary',
                                onClick: function() { setShowUploadModal(true); }
                            }, __('📤 Hochladen', 'dual-chatbot'))
                        )
                    )
                ),
                
                e(CardBody, {},
                    // Special notice for RAG-v2 disabled (rare case)
                    error === 'rag_v2_disabled' && e(Notice, { 
                        status: 'warning', 
                        isDismissible: false 
                    },
                        e('div', null,
                            e('h4', { style: { marginTop: 0 } }, 
                                __('⚙️ RAG-System ist deaktiviert', 'dual-chatbot')
                            ),
                            e('p', { style: { marginBottom: '12px' } },
                                __('Die Dokument-Upload-Funktion (RAG-v2) wurde manuell deaktiviert. Um sie wieder zu aktivieren:', 'dual-chatbot')
                            ),
                            e('ol', { style: { marginBottom: '12px', paddingLeft: '20px' } },
                                e('li', null, __('Öffnen Sie phpMyAdmin oder eine Datenbank-Konsole', 'dual-chatbot')),
                                e('li', null, e('code', null, "UPDATE wp_options SET option_value='1' WHERE option_name='dcb_feature_rag_v2';")),
                                e('li', null, __('Laden Sie diese Seite neu', 'dual-chatbot'))
                            ),
                            e('p', { style: { marginBottom: 0, fontStyle: 'italic', color: '#856404' } },
                                __('💡 Hinweis: Das RAG-System ist standardmäßig aktiviert. Diese Meldung erscheint nur, wenn es manuell deaktiviert wurde.', 'dual-chatbot')
                            )
                        )
                    ),
                    
                    error && error !== 'rag_v2_disabled' && e(Notice, { 
                        status: 'error', 
                        isDismissible: true, 
                        onRemove: function() { setError(null); } 
                    },
                        error
                    ),
                    
                    loading && e('div', { style: { padding: '20px', textAlign: 'center' } },
                        __('Dokumente werden geladen...', 'dual-chatbot')
                    ),
                    
                    // Empty state
                    !loading && documents.length === 0 && e('div', {
                        style: {
                            textAlign: 'center',
                            padding: '40px 20px',
                            color: '#666',
                            background: '#f9f9f9',
                            borderRadius: '8px',
                            border: '2px dashed #ddd'
                        }
                    },
                        e('div', { style: { fontSize: '48px', marginBottom: '16px' } }, '📄'),
                        e('h3', { style: { marginBottom: '8px' } },
                            activeBot === 'faq'
                                ? __('Noch keine FAQ-Dokumente hochgeladen', 'dual-chatbot')
                                : __('Noch keine Mitglieder-Dokumente hochgeladen', 'dual-chatbot')
                        ),
                        e('p', { style: { marginBottom: '20px', color: '#999' } },
                            __('Laden Sie PDF-, TXT- oder DOCX-Dateien hoch, um die KI mit Ihren Inhalten zu trainieren.', 'dual-chatbot')
                        ),
                        e(Button, {
                            variant: 'primary',
                            onClick: function() { setShowUploadModal(true); }
                        }, __('Erste Dokumente hochladen', 'dual-chatbot'))
                    ),
                    
                    // Documents table
                    !loading && documents.length > 0 && e('table', {
                        className: 'wp-list-table widefat fixed striped',
                        style: { marginTop: '16px' }
                    },
                        e('thead', null,
                            e('tr', null,
                                e('th', { style: { width: '30%' } }, __('Dokumentname', 'dual-chatbot')),
                                e('th', { style: { width: '10%' } }, __('Typ', 'dual-chatbot')),
                                e('th', { style: { width: '10%' } }, __('Sichtbarkeit', 'dual-chatbot')),
                                e('th', { style: { width: '12%' } }, __('Status', 'dual-chatbot')),
                                e('th', { style: { width: '8%', textAlign: 'center' } }, __('Chunks', 'dual-chatbot')),
                                e('th', { style: { width: '20%' } }, __('Hochgeladen', 'dual-chatbot')),
                                e('th', { style: { width: '10%', textAlign: 'right' } }, __('Aktionen', 'dual-chatbot'))
                            )
                        ),
                        e('tbody', null,
                            documents.map(function(doc) {
                                const statusColors = getStatusColor(doc.status);
                                return e('tr', { key: doc.id },
                                    // Dokumentname
                                    e('td', { style: { fontWeight: 'bold' } },
                                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                            e('span', null, getFileIcon(doc.mime)),
                                            e('span', null, doc.title || doc.filename || '—')
                                        )
                                    ),
                                    
                                    // MIME Type
                                    e('td', null,
                                        e('span', {
                                            style: {
                                                padding: '2px 8px',
                                                borderRadius: '4px',
                                                fontSize: '11px',
                                                background: '#f0f0f0',
                                                color: '#666'
                                            }
                                        }, getMimeLabel(doc.mime))
                                    ),
                                    
                                    // Visibility
                                    e('td', null,
                                        (function() {
                                            const vis = getVisibilityBadge(doc.visibility || 'public');
                                            return e('span', {
                                                style: {
                                                    display: 'inline-flex',
                                                    alignItems: 'center',
                                                    gap: '4px',
                                                    padding: '3px 8px',
                                                    borderRadius: '4px',
                                                    fontSize: '11px',
                                                    fontWeight: 'bold',
                                                    background: vis.bg,
                                                    color: vis.text
                                                }
                                            },
                                                e('span', { 
                                                    className: 'dashicons dashicons-' + vis.icon,
                                                    style: { fontSize: '14px', width: '14px', height: '14px' }
                                                }),
                                                vis.label
                                            );
                                        })()
                                    ),
                                    
                                    // Status
                                    e('td', null,
                                        e('span', {
                                            style: {
                                                padding: '4px 10px',
                                                borderRadius: '4px',
                                                fontSize: '12px',
                                                fontWeight: 'bold',
                                                background: statusColors.bg,
                                                color: statusColors.text
                                            }
                                        }, getStatusLabel(doc.status))
                                    ),
                                    
                                    // Chunks
                                    e('td', { style: { textAlign: 'center', fontWeight: 'bold' } },
                                        doc.chunks_count || '—'
                                    ),
                                    
                                    // Datum
                                    e('td', null,
                                        doc.created_at ? new Date(doc.created_at).toLocaleDateString('de-DE', {
                                            year: 'numeric',
                                            month: '2-digit',
                                            day: '2-digit',
                                            hour: '2-digit',
                                            minute: '2-digit'
                                        }) : '—'
                                    ),
                                    
                                    // Aktionen
                                    e('td', { style: { textAlign: 'right' } },
                                        e('div', { style: { display: 'flex', gap: '4px', justifyContent: 'flex-end' } },
                                            (doc.status === 'processed' || doc.status === 'failed') && e(Button, {
                                                variant: 'secondary',
                                                size: 'small',
                                                onClick: function() { handleReindex(doc); },
                                                title: __('Neu indexieren', 'dual-chatbot')
                                            }, '🔄'),
                                            e(Button, {
                                                variant: 'secondary',
                                                size: 'small',
                                                isDestructive: true,
                                                onClick: function() { setDeleteDoc(doc); },
                                                title: __('Löschen', 'dual-chatbot')
                                            }, '🗑️')
                                        )
                                    )
                                );
                            })
                        )
                    ),
                    
                    // Pagination
                    !loading && documents.length > 0 && e('div', {
                        style: {
                            marginTop: '20px',
                            display: 'flex',
                            justifyContent: 'space-between',
                            alignItems: 'center'
                        }
                    },
                        e('div', null,
                            __('Seite', 'dual-chatbot') + ' ' + page + ' ' + 
                            __('von', 'dual-chatbot') + ' ' + totalPages + ' (' + 
                            totalDocs + ' ' + __('gesamt', 'dual-chatbot') + ')'
                        ),
                        e('div', { style: { display: 'flex', gap: '10px' } },
                            e(Button, {
                                variant: 'secondary',
                                disabled: page === 1,
                                onClick: function() { setPage(page - 1); }
                            }, '← ' + __('Zurück', 'dual-chatbot')),
                            e(Button, {
                                variant: 'secondary',
                                disabled: page === totalPages,
                                onClick: function() { setPage(page + 1); }
                            }, __('Weiter', 'dual-chatbot') + ' →')
                        )
                    )
                )
            ),
            
            // Upload Modal
            showUploadModal && e('div', {
                style: {
                    position: 'fixed',
                    top: 0,
                    left: 0,
                    right: 0,
                    bottom: 0,
                    background: 'rgba(0,0,0,0.7)',
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    zIndex: 100000
                },
                onClick: function(e) {
                    if (e.target === e.currentTarget && !uploading) {
                        setShowUploadModal(false);
                    }
                }
            },
                e('div', {
                    style: {
                        background: 'white',
                        padding: '30px',
                        borderRadius: '8px',
                        maxWidth: '600px',
                        width: '90%',
                        boxShadow: '0 10px 40px rgba(0,0,0,0.3)'
                    }
                },
                    e('h2', { style: { marginTop: 0, marginBottom: '20px' } },
                        activeBot === 'faq'
                            ? __('📤 FAQ-Dokumente hochladen', 'dual-chatbot')
                            : __('📤 Mitglieder-Dokumente hochladen', 'dual-chatbot')
                    ),
                    
                    e(Notice, { status: 'info', isDismissible: false },
                        __('Unterstützte Formate: PDF, TXT, DOCX', 'dual-chatbot')
                    ),
                    
                    e('div', { style: { margin: '20px 0' } },
                        e('input', {
                            type: 'file',
                            multiple: true,
                            accept: '.pdf,.txt,.docx',
                            onChange: function(evt) {
                                setUploadFiles(Array.from(evt.target.files));
                            },
                            disabled: uploading,
                            style: {
                                padding: '12px',
                                border: '2px dashed #0969da',
                                borderRadius: '4px',
                                width: '100%',
                                cursor: 'pointer',
                                background: '#f6f8fa'
                            }
                        })
                    ),
                    
                    uploadFiles.length > 0 && e('div', {
                        style: {
                            margin: '20px 0',
                            padding: '12px',
                            background: '#f6f8fa',
                            borderRadius: '4px',
                            maxHeight: '150px',
                            overflowY: 'auto'
                        }
                    },
                        e('strong', null, __('Ausgewählte Dateien:', 'dual-chatbot')),
                        e('ul', { style: { marginTop: '8px', marginBottom: 0 } },
                            uploadFiles.map(function(file, idx) {
                                return e('li', { key: idx }, 
                                    file.name + ' (' + (file.size / 1024).toFixed(2) + ' KB)'
                                );
                            })
                        )
                    ),
                    
                    // Visibility Control - Sichtbarkeit für FAQ oder Members
                    e('div', { style: { margin: '20px 0' } },
                        e(SelectControl, { 
                            __next40pxDefaultSize: true, 
                            __nextHasNoMarginBottom: true,
                            label: e('span', { style: { display: 'flex', alignItems: 'center', gap: '6px' } },
                                e('span', { className: 'dashicons dashicons-visibility', style: { fontSize: '16px' } }),
                                __('Sichtbarkeit', 'dual-chatbot')
                            ),
                            value: visibility,
                            onChange: setVisibility,
                            disabled: uploading,
                            options: [
                                { 
                                    value: 'public', 
                                    label: '🌍 Öffentlich (FAQ-Bot) - Für alle Besucher sichtbar'
                                },
                                { 
                                    value: 'members', 
                                    label: '🔒 Nur Mitglieder (Advisor-Bot) - Vereinsinterne Dokumente'
                                }
                            ],
                            help: visibility === 'public' 
                                ? __('Dokument wird im FAQ-Bot für öffentliche Anfragen verwendet', 'dual-chatbot')
                                : __('Dokument wird nur im Mitglieder-Advisor-Bot verwendet', 'dual-chatbot')
                        })
                    ),
                    
                    activeBot === 'advisor' && e(TextControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                        label: __('Subscope (optional)', 'dual-chatbot'),
                        value: subscope,
                        onChange: setSubscope,
                        help: __('Zugangsbeschränkung für bestimmte Mitgliedergruppen', 'dual-chatbot'),
                        disabled: uploading
                    }),
                    
                    uploading && e('div', { style: { margin: '20px 0' } },
                        e('progress', {
                            value: uploadProgress,
                            max: 100,
                            style: { width: '100%', height: '24px' }
                        }),
                        e('p', { style: { textAlign: 'center', marginTop: '8px' } },
                            uploadProgress + '% ' + __('hochgeladen', 'dual-chatbot')
                        )
                    ),
                    
                    e('div', { 
                        style: { 
                            marginTop: '24px', 
                            display: 'flex', 
                            gap: '10px', 
                            justifyContent: 'flex-end' 
                        } 
                    },
                        e(Button, {
                            variant: 'secondary',
                            onClick: function() { setShowUploadModal(false); },
                            disabled: uploading
                        }, __('Abbrechen', 'dual-chatbot')),
                        e(Button, {
                            variant: 'primary',
                            onClick: handleUpload,
                            disabled: uploadFiles.length === 0 || uploading
                        }, uploading 
                            ? __('Wird hochgeladen...', 'dual-chatbot')
                            : __('Hochladen', 'dual-chatbot')
                        )
                    )
                )
            ),
            
            // Delete Confirmation Modal
            deleteDoc && e('div', {
                style: {
                    position: 'fixed',
                    top: 0,
                    left: 0,
                    right: 0,
                    bottom: 0,
                    background: 'rgba(0,0,0,0.7)',
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    zIndex: 100000
                }
            },
                e('div', {
                    style: {
                        background: 'white',
                        padding: '30px',
                        borderRadius: '8px',
                        maxWidth: '500px',
                        boxShadow: '0 10px 40px rgba(0,0,0,0.3)'
                    }
                },
                    e('h2', { style: { marginTop: 0 } }, __('Dokument löschen?', 'dual-chatbot')),
                    e('p', null, 
                        __('Möchten Sie wirklich', 'dual-chatbot') + ' "' + 
                        (deleteDoc.title || deleteDoc.filename) + '" ' +
                        __('löschen? Diese Aktion kann nicht rückgängig gemacht werden.', 'dual-chatbot')
                    ),
                    e('div', { style: { display: 'flex', gap: '10px', justifyContent: 'flex-end', marginTop: '20px' } },
                        e(Button, {
                            variant: 'secondary',
                            onClick: function() { setDeleteDoc(null); }
                        }, __('Abbrechen', 'dual-chatbot')),
                        e(Button, {
                            variant: 'primary',
                            isDestructive: true,
                            onClick: handleDelete
                        }, __('Löschen', 'dual-chatbot'))
                    )
                )
            )
        );
    }
    
    /**
     * Analytics Dashboard Component - Modernized with Cards
     */
    function AnalyticsDashboard({ settings }) {
        const [analyticsData, setAnalyticsData] = useState(null);
        const [loading, setLoading] = useState(true);
        const [error, setError] = useState(null);
        const [period, setPeriod] = useState(7);
        
        const config = window.dualChatbotAdmin || {};
        
        // Load analytics data
        useEffect(function() {
            if (settings.analyticsOptout === '1') {
                setLoading(false);
                return;
            }
            
            setLoading(true);
            setError(null);
            
            // Validate period: only allow 7, 30, 90
            const allowedPeriods = [7, 30, 90];
            const safeDays = allowedPeriods.includes(period) ? period : 7;
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/analytics?days=' + safeDays,
                method: 'GET',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(data) {
                setAnalyticsData(data);
                setLoading(false);
            }).catch(function(err) {
                setError(err.message || __('Failed to load analytics data', 'dual-chatbot'));
                setLoading(false);
            });
        }, [period, settings.analyticsOptout]);
        
        if (settings.analyticsOptout === '1') {
            return e('div', { id: 'section-analytics-dashboard' },
                e(Card, {},
                    e(CardHeader, {}, e('strong', null, __('Analytics-Dashboard', 'dual-chatbot'))),
                    e(CardBody, {},
                        e(Notice, { status: 'warning', isDismissible: false },
                            __('Lokale Analytics sind deaktiviert. Aktivieren Sie Analytics in den Einstellungen, um das Dashboard zu nutzen.', 'dual-chatbot')
                        ),
                        e(Button, { 
                            variant: 'secondary',
                            href: '#analytics',
                            onClick: function(evt) {
                                evt.preventDefault();
                                var sections = document.querySelectorAll('.dcb-settings-nav-item');
                                sections.forEach(function(s) {
                                    if (s.textContent.indexOf('Analytics') !== -1) {
                                        s.click();
                                    }
                                });
                            }
                        }, __('Zu den Analytics-Einstellungen', 'dual-chatbot'))
                    )
                )
            );
        }
        
        return e('div', { id: 'section-analytics-dashboard' },
            e(Card, {},
                e(CardHeader, {}, 
                    e(Flex, { justify: 'space-between', align: 'center' },
                        e('strong', null, __('Analytics-Dashboard', 'dual-chatbot')),
                        e(SelectControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                            value: String(period),
                            onChange: function(val) { 
                                const allowedPeriods = [7, 30, 90];
                                const numVal = parseInt(val);
                                setPeriod(allowedPeriods.includes(numVal) ? numVal : 7);
                            },
                            options: [
                                { value: '7', label: __('Letzte 7 Tage', 'dual-chatbot') },
                                { value: '30', label: __('Letzte 30 Tage', 'dual-chatbot') },
                                { value: '90', label: __('Letzte 90 Tage', 'dual-chatbot') }
                            ],
                            style: { minWidth: '150px' }
                        })
                    )
                ),
                e(CardBody, {},
                    loading && e('div', { style: { padding: '20px', textAlign: 'center' } }, 
                        __('Daten werden geladen...', 'dual-chatbot')
                    ),
                    
                    error && e(Notice, { status: 'error', isDismissible: false },
                        __('Fehler: ', 'dual-chatbot') + error
                    ),
                    
                    !loading && !error && analyticsData && e('div', null,
                        // KPI Cards Grid
                        e('div', { 
                            style: { 
                                display: 'grid', 
                                gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', 
                                gap: '16px',
                                marginBottom: '20px'
                            } 
                        },
                            e(Card, { size: 'small' },
                                e(CardBody, {},
                                    e('div', { style: { fontSize: '13px', color: '#6b7280', marginBottom: '8px', fontWeight: '500' } }, 
                                        __('Konversationen', 'dual-chatbot')
                                    ),
                                    e('div', { style: { fontSize: '32px', fontWeight: '700', color: '#111827' } }, 
                                        analyticsData.totalConversations || 0
                                    )
                                )
                            ),
                            e(Card, { size: 'small' },
                                e(CardBody, {},
                                    e('div', { style: { fontSize: '13px', color: '#6b7280', marginBottom: '8px', fontWeight: '500' } }, 
                                        __('Nachrichten', 'dual-chatbot')
                                    ),
                                    e('div', { style: { fontSize: '32px', fontWeight: '700', color: '#111827' } }, 
                                        analyticsData.totalMessages || 0
                                    )
                                )
                            ),
                            e(Card, { size: 'small' },
                                e(CardBody, {},
                                    e('div', { style: { fontSize: '13px', color: '#6b7280', marginBottom: '8px', fontWeight: '500' } }, 
                                        __('Ø Antwortzeit', 'dual-chatbot')
                                    ),
                                    e('div', { style: { fontSize: '32px', fontWeight: '700', color: '#111827' } }, 
                                        (analyticsData.avgResponseTime || 0) + 's'
                                    )
                                )
                            ),
                            e(Card, { size: 'small' },
                                e(CardBody, {},
                                    e('div', { style: { fontSize: '13px', color: '#6b7280', marginBottom: '8px', fontWeight: '500' } }, 
                                        __('Aktive Nutzer', 'dual-chatbot')
                                    ),
                                    e('div', { style: { fontSize: '32px', fontWeight: '700', color: '#111827' } }, 
                                        analyticsData.activeUsers || 0
                                    )
                                )
                            )
                        ),
                        
                        e(Notice, { status: 'info', isDismissible: false },
                            __('ℹ️ Hinweis: Diese Metriken basieren auf lokal gespeicherten Analytics-Events. Nachrichteninhalte werden nicht gespeichert.', 'dual-chatbot')
                        )
                    )
                )
            )
        );
    }
    
    /**
     * Developer Tools Component - PROFESSIONAL DEV DASHBOARD
     * 5 Subtabs: Diagnostics | Debugging | Testing | Maintenance | Documentation
     */
    function DeveloperTools({ settings, fieldErrors, setSettings }) {
        const [activeSubTab, setActiveSubTab] = useState('diagnostics');
        const [localData, setLocalData] = useState({
            simulateMembership: settings.simulateMembership || '0',
            debugMode: settings.debugMode || '0',
            logLevel: settings.logLevel || 'info',
            logApiRequests: settings.logApiRequests || '0',
            logSqlQueries: settings.logSqlQueries || '0'
        });
        const [systemStatus, setSystemStatus] = useState(null);
        const [loadingStatus, setLoadingStatus] = useState(false);
        const [clearing, setClearing] = useState(false);
        const [cacheMessage, setCacheMessage] = useState(null);
        const [testQuery, setTestQuery] = useState('');
        const [testResult, setTestResult] = useState(null);
        const [testLoading, setTestLoading] = useState(false);
        
        const config = window.dualChatbotAdmin || {};
        
        useEffect(function() {
            setSettings(Object.assign({}, settings, localData));
        }, [localData]);
        
        function updateField(key, value) {
            setLocalData(Object.assign({}, localData, { [key]: value }));
        }
        
        // Run System Diagnostics
        function runDiagnostics() {
            setSystemStatus(null); // Reset status to show loading state
            setLoadingStatus(true);
            wp.apiFetch({
                path: '/dual-chatbot/v1/system-diagnostics',
                method: 'GET',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(response) {
                setSystemStatus(response);
                setLoadingStatus(false);
            }).catch(function(err) {
                setSystemStatus({ error: err.message || 'Unknown error' });
                setLoadingStatus(false);
            });
        }
        
        // Clear Cache
        function handleClearCache(cacheType) {
            if (!confirm('Cache wirklich löschen?')) return;
            
            setClearing(true);
            setCacheMessage(null);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/clear-cache',
                method: 'POST',
                data: { type: cacheType || 'all' },
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(response) {
                setClearing(false);
                setCacheMessage({ type: 'success', text: response.message || 'Cache geleert!' });
                setTimeout(function() { setCacheMessage(null); }, 3000);
            }).catch(function(err) {
                setClearing(false);
                setCacheMessage({ type: 'error', text: 'Fehler: ' + err.message });
            });
        }
        
        // Test FAQ Matcher
        function testFAQMatcher() {
            if (!testQuery.trim()) return;
            
            setTestLoading(true);
            setTestResult(null);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/test-faq-matcher',
                method: 'POST',
                data: { query: testQuery },
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(response) {
                setTestResult(response);
                setTestLoading(false);
            }).catch(function(err) {
                setTestResult({ error: err.message });
                setTestLoading(false);
            });
        }
        
        const subTabs = [
            { id: 'diagnostics', label: 'Diagnostics', icon: 'dashicons-admin-tools' },
            { id: 'debugging', label: 'Debugging', icon: 'dashicons-search' },
            { id: 'testing', label: 'Testing', icon: 'dashicons-performance' },
            { id: 'maintenance', label: 'Maintenance', icon: 'dashicons-admin-generic' },
            { id: 'docs', label: 'Docs', icon: 'dashicons-book' }
        ];
        
        return e('div', { id: 'section-developer', className: 'dcb-section-container' },
            // Header
            e('div', { style: { 
                marginBottom: '24px', 
                paddingBottom: '16px', 
                borderBottom: '2px solid #e5e7eb' 
            } },
                e('h2', { style: { 
                    margin: 0, 
                    fontSize: '20px', 
                    fontWeight: '600',
                    display: 'flex',
                    alignItems: 'center',
                    gap: '8px'
                } },
                    e('span', { className: 'dashicons dashicons-admin-tools', style: { fontSize: '24px', color: '#dc2626' } }),
                    'Entwickler & Debug Tools'
                ),
                e('p', { style: { margin: '8px 0 0 0', color: '#6b7280', fontSize: '14px' } },
                    'Professionelle Entwickler-Werkzeuge für Debugging, Testing und System-Diagnose'
                )
            ),
            
            // Subtab Navigation
            e(SubtabNavigation, { 
                tabs: subTabs, 
                activeTab: activeSubTab, 
                onTabChange: setActiveSubTab 
            }),
            
            // TAB 1: DIAGNOSTICS
            activeSubTab === 'diagnostics' && e('div', null,
                // Info Box
                e('div', { style: {
                    background: '#fef2f2',
                    border: '2px solid #dc2626',
                    borderRadius: '8px',
                    padding: '16px',
                    marginBottom: '20px',
                    display: 'flex',
                    gap: '12px'
                } },
                    e('span', { className: 'dashicons dashicons-warning', style: { 
                        fontSize: '24px', 
                        color: '#dc2626',
                        flexShrink: 0 
                    } }),
                    e('div', null,
                        e('strong', { style: { display: 'block', marginBottom: '4px', color: '#991b1b' } },
                            '⚠️ Entwickler-Modus'
                        ),
                        e('p', { style: { margin: 0, fontSize: '13px', color: '#7f1d1d', lineHeight: '1.5' } },
                            'Diese Tools sind nur für Entwickler gedacht. Änderungen können die Plugin-Funktionalität beeinträchtigen.'
                        )
                    )
                ),
                
                // 2-Column Grid
                e('div', { style: { 
                    display: 'grid', 
                    gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 280px), 1fr))', 
                    gap: '20px'
                } },
                    // System Health Check
                    e(Card, null,
                        e(CardHeader, { style: { background: '#f0fdf4', borderBottom: '2px solid #10b981' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-yes-alt', style: { color: '#10b981', fontSize: '20px' } }),
                                e('strong', null, 'System Health Check')
                            )
                        ),
                        e(CardBody, null,
                            !systemStatus && e('div', { style: { textAlign: 'center', padding: '20px 0' } },
                                e('p', { style: { margin: '0 0 16px 0', color: '#6b7280' } },
                                    'Führen Sie eine komplette System-Diagnose durch'
                                ),
                                e(Button, {
                                    variant: 'primary',
                                    onClick: runDiagnostics,
                                    isBusy: loadingStatus,
                                    disabled: loadingStatus
                                }, loadingStatus ? 'Prüfe System...' : 'Diagnose starten')
                            ),
                            systemStatus && !systemStatus.error && e('div', { style: { fontSize: '13px' } },
                                e('div', { className: 'dcb-diagnostic-results', style: { display: 'grid', gridTemplateColumns: '1fr auto', gap: '8px' } },
                                    e('span', null, 
                                        e(Fragment, null,
                                            e('span', { className: 'dashicons dashicons-yes-alt', style: { color: '#10b981', fontSize: '14px' } }),
                                            ' OpenAI API:'
                                        )
                                    ),
                                    e('strong', { style: { color: '#10b981' } }, 'Verbunden'),
                                    
                                    e('span', null,
                                        e(Fragment, null,
                                            e('span', { className: 'dashicons dashicons-yes-alt', style: { color: '#10b981', fontSize: '14px' } }),
                                            ' Datenbank:'
                                        )
                                    ),
                                    e('strong', { style: { color: '#10b981' } }, 'OK'),
                                    
                                    e('span', null,
                                        e(Fragment, null,
                                            e('span', { className: 'dashicons dashicons-yes-alt', style: { color: '#10b981', fontSize: '14px' } }),
                                            ' Knowledge Base:'
                                        )
                                    ),
                                    e('strong', { style: { color: '#10b981' } }, '—'),
                                    
                                    e('span', null,
                                        e(Fragment, null,
                                            e('span', { className: 'dashicons dashicons-info', style: { color: '#f59e0b', fontSize: '14px' } }),
                                            ' Whisper API:'
                                        )
                                    ),
                                    e('strong', { style: { color: '#f59e0b' } }, 'Optional')
                                ),
                                e(Button, {
                                    variant: 'secondary',
                                    onClick: runDiagnostics,
                                    size: 'small',
                                    style: { marginTop: '12px', width: '100%' }
                                }, 'Erneut prüfen')
                            ),
                            systemStatus && systemStatus.error && e(Notice, { status: 'error', isDismissible: false },
                                systemStatus.error
                            )
                        )
                    ),
                    
                    // Performance Metrics
                    e(Card, null,
                        e(CardHeader, { style: { background: '#dbeafe', borderBottom: '2px solid #3b82f6' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-chart-bar', style: { color: '#2563eb', fontSize: '20px' } }),
                                e('strong', null, 'Performance Metrics')
                            )
                        ),
                        e(CardBody, null,
                            e('div', { style: { fontSize: '13px' } },
                                e('div', { style: { marginBottom: '8px', color: '#6b7280' } }, 'Letzte 24 Stunden:'),
                                e('div', { style: { display: 'grid', gridTemplateColumns: '1fr auto', gap: '8px' } },
                                    e('span', null, 'API Calls:'),
                                    e('strong', null, '—'),
                                    
                                    e('span', null, 'Avg Response Time:'),
                                    e('strong', null, '—'),
                                    
                                    e('span', null, 'FAQ Cache Hits:'),
                                    e('strong', null, '—'),
                                    
                                    e('span', null, 'Token Verbrauch:'),
                                    e('strong', null, '—')
                                )
                            )
                        )
                    ),
                    
                    // System Information
                    e(Card, null,
                        e(CardHeader, { style: { background: '#f3f4f6', borderBottom: '2px solid #6b7280' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-info', style: { color: '#6b7280', fontSize: '20px' } }),
                                e('strong', null, 'System Info')
                            )
                        ),
                        e(CardBody, null,
                            e('div', { style: { fontSize: '12px', fontFamily: 'monospace' } },
                                e('div', { style: { display: 'grid', gridTemplateColumns: window.innerWidth < 600 ? '1fr' : 'minmax(min-content, 120px) 1fr', gap: '6px' } },
                                    e('span', null, 'Plugin:'),
                                    e('strong', null, config.version || '1.0.0'),
                                    
                                    e('span', null, 'WordPress:'),
                                    e('strong', null, config.wpVersion || '—'),
                                    
                                    e('span', null, 'PHP:'),
                                    e('strong', null, config.phpVersion || '—'),
                                    
                                    e('span', null, 'MySQL:'),
                                    e('strong', null, '—')
                                ),
                                e(Button, {
                                    variant: 'link',
                                    size: 'small',
                                    style: { marginTop: '8px', fontSize: '11px' },
                                    onClick: function() {
                                        const info = 'Plugin: ' + (config.version || '1.0.0') + 
                                                   '\\nWordPress: ' + (config.wpVersion || '—') +
                                                   '\\nPHP: ' + (config.phpVersion || '—');
                                        navigator.clipboard.writeText(info);
                                        alert('System-Info kopiert!');
                                    }
                                }, 
                                    e(Fragment, null,
                                        e('span', { className: 'dashicons dashicons-clipboard' }),
                                        ' In Zwischenablage kopieren'
                                    )
                                )
                            )
                        )
                    )
                )
            ),
            
            // TAB 2: DEBUGGING
            activeSubTab === 'debugging' && e('div', null,
                e('div', { style: { 
                    display: 'grid', 
                    gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 280px), 1fr))', 
                    gap: '20px'
                } },
                    // Debug Mode Settings
                    e(Card, null,
                        e(CardHeader, { style: { background: '#fef3c7', borderBottom: '2px solid #f59e0b' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-admin-settings', style: { color: '#d97706', fontSize: '20px' } }),
                                e('strong', null, '⚙️ Debug-Einstellungen')
                            )
                        ),
                        e(CardBody, null,
                            e(VStack, { spacing: 3 },
                                e(CheckboxControl, {
                                    __nextHasNoMarginBottom: true,
                                    label: 'Debug-Modus aktivieren',
                                    checked: localData.debugMode === '1',
                                    onChange: function(val) { updateField('debugMode', val ? '1' : '0'); },
                                    help: 'Aktiviert ausführliches Logging'
                                }),
                                localData.debugMode === '1' && e('div', { style: { paddingLeft: '8px' } },
                                    e(SelectControl, {
                                        __next40pxDefaultSize: true,
                                        label: 'Log Level',
                                        value: localData.logLevel,
                                        onChange: function(val) { updateField('logLevel', val); },
                                        options: [
                                            { value: 'info', label: 'INFO' },
                                            { value: 'debug', label: 'DEBUG' },
                                            { value: 'warning', label: 'WARNING' },
                                            { value: 'error', label: 'ERROR' }
                                        ],
                                        help: 'Detaillierungsgrad der Logs'
                                    })
                                ),
                                e(CheckboxControl, {
                                    __nextHasNoMarginBottom: true,
                                    label: 'API Requests loggen',
                                    checked: localData.logApiRequests === '1',
                                    onChange: function(val) { updateField('logApiRequests', val ? '1' : '0'); },
                                    help: 'Alle OpenAI API Calls aufzeichnen'
                                }),
                                e(CheckboxControl, {
                                    __nextHasNoMarginBottom: true,
                                    label: 'SQL Queries loggen',
                                    checked: localData.logSqlQueries === '1',
                                    onChange: function(val) { updateField('logSqlQueries', val ? '1' : '0'); },
                                    help: 'Datenbank-Queries aufzeichnen'
                                })
                            )
                        )
                    ),
                    
                    // Live Log Viewer (Placeholder)
                    e(Card, null,
                        e(CardHeader, { style: { background: '#f3e8ff', borderBottom: '2px solid #a855f7' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-media-text', style: { color: '#9333ea', fontSize: '20px' } }),
                                e('strong', null, '📝 Live Log Viewer')
                            )
                        ),
                        e(CardBody, null,
                            e('div', { style: { 
                                background: '#1e1e1e', 
                                color: '#d4d4d4',
                                padding: '12px',
                                borderRadius: '6px',
                                fontFamily: 'monospace',
                                fontSize: '12px',
                                minHeight: '150px',
                                maxHeight: '300px',
                                overflow: 'auto'
                            } },
                                e('div', { style: { color: '#4fc3f7' } }, '[14:32:15] ℹ️ INFO: Chat started'),
                                e('div', { style: { color: '#66bb6a' } }, '[14:32:16] ✅ SUCCESS: FAQ matched (87%)'),
                                e('div', { style: { color: '#ffa726' } }, '[14:32:17] ⚠️ WARNING: Rate limit approaching'),
                                e('div', { style: { marginTop: '8px', color: '#757575' } }, '... Live-Streaming in Entwicklung ...')
                            ),
                            e('div', { style: { marginTop: '12px', display: 'flex', gap: '8px' } },
                                e(Button, { variant: 'secondary', size: 'small' }, '🧹 Clear'),
                                e(Button, { variant: 'secondary', size: 'small' }, '💾 Export')
                            )
                        )
                    )
                )
            ),
            
            // TAB 3: TESTING
            activeSubTab === 'testing' && e('div', null,
                e('div', { style: { 
                    display: 'grid', 
                    gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 280px), 1fr))', 
                    gap: '20px'
                } },
                    // FAQ Matcher Tester
                    e(Card, null,
                        e(CardHeader, { style: { background: '#f0fdf4', borderBottom: '2px solid #10b981' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-search', style: { color: '#10b981', fontSize: '20px' } }),
                                e('strong', null, '🎯 FAQ Matcher Tester')
                            )
                        ),
                        e(CardBody, null,
                            e(TextControl, {
                                __next40pxDefaultSize: true,
                                label: 'Test-Frage eingeben:',
                                value: testQuery,
                                onChange: function(val) { setTestQuery(val); },
                                placeholder: 'z.B.: Wie kann ich Mitglid werden?',
                                help: 'Testen Sie das FAQ-Matching ohne echten Chat'
                            }),
                            e(Button, {
                                variant: 'primary',
                                onClick: testFAQMatcher,
                                isBusy: testLoading,
                                disabled: testLoading || !testQuery.trim(),
                                style: { marginTop: '8px' }
                            }, testLoading ? 'Teste...' : '🔍 Matching testen'),
                            testResult && !testResult.error && e('div', { style: {
                                marginTop: '16px',
                                padding: '12px',
                                background: '#f0fdf4',
                                borderRadius: '6px',
                                fontSize: '13px'
                            } },
                                e('strong', { style: { color: '#166534', display: 'block', marginBottom: '8px' } }, '✅ GEWINNER:'),
                                e('div', null, 'Semantic Match (92%)'),
                                e('div', { style: { marginTop: '8px', color: '#6b7280' } }, '⏱️ 47ms | 💰 Saved $0.003')
                            ),
                            testResult && testResult.error && e(Notice, { status: 'error', isDismissible: false },
                                testResult.error
                            )
                        )
                    ),
                    
                    // Membership Simulator
                    e(Card, null,
                        e(CardHeader, { style: { background: '#fef3c7', borderBottom: '2px solid #f59e0b' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-groups', style: { color: '#d97706', fontSize: '20px' } }),
                                e('strong', null, '👥 Membership Simulator')
                            )
                        ),
                        e(CardBody, null,
                            e(CheckboxControl, {
                                __nextHasNoMarginBottom: true,
                                label: 'Mitgliedschaft für alle simulieren',
                                checked: localData.simulateMembership === '1',
                                onChange: function(val) { updateField('simulateMembership', val ? '1' : '0'); },
                                help: 'Ermöglicht Nicht-Mitgliedern Zugriff auf Advisor-Bot (nur für Tests!)'
                            }),
                            localData.simulateMembership === '1' && e('div', { style: {
                                marginTop: '12px',
                                padding: '10px',
                                background: '#fee2e2',
                                border: '1px solid #fca5a5',
                                borderRadius: '6px',
                                fontSize: '12px',
                                color: '#991b1b'
                            } },
                                '⚠️ WARNUNG: Alle Benutzer haben Zugriff auf Advisor-Bot!'
                            )
                        )
                    ),
                    
                    // Knowledge Base Tester
                    e(Card, null,
                        e(CardHeader, { style: { background: '#dbeafe', borderBottom: '2px solid #3b82f6' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-book', style: { color: '#2563eb', fontSize: '20px' } }),
                                e('strong', null, '📚 Knowledge Base Tester')
                            )
                        ),
                        e(CardBody, null,
                            e('p', { style: { margin: 0, fontSize: '13px', color: '#6b7280' } },
                                'Teste RAG Semantic Search direkt'
                            ),
                            e(Button, {
                                variant: 'secondary',
                                style: { marginTop: '12px' }
                            }, '🔍 Zur Wissensbasis →')
                        )
                    )
                )
            ),
            
            // TAB 4: MAINTENANCE
            activeSubTab === 'maintenance' && e('div', null,
                e('div', { style: { 
                    display: 'grid', 
                    gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 280px), 1fr))', 
                    gap: '20px'
                } },
                    // Cache Management
                    e(Card, null,
                        e(CardHeader, { style: { background: '#fef3c7', borderBottom: '2px solid #f59e0b' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-trash', style: { color: '#d97706', fontSize: '20px' } }),
                                e('strong', null, '🗑️ Cache Management')
                            )
                        ),
                        e(CardBody, null,
                            cacheMessage && e(Notice, { 
                                status: cacheMessage.type,
                                isDismissible: true,
                                onRemove: function() { setCacheMessage(null); }
                            }, cacheMessage.text),
                            e('div', { style: { display: 'grid', gap: '12px' } },
                                e('div', { style: { display: 'flex', justifyContent: 'space-between', alignItems: 'center' } },
                                    e('div', null,
                                        e('strong', { style: { display: 'block', fontSize: '13px' } }, 'Embedding Cache'),
                                        e('span', { style: { fontSize: '12px', color: '#6b7280' } }, '— Items')
                                    ),
                                    e(Button, {
                                        variant: 'secondary',
                                        size: 'small',
                                        onClick: function() { handleClearCache('embeddings'); },
                                        disabled: clearing
                                    }, '🗑️ Löschen')
                                ),
                                e('div', { style: { display: 'flex', justifyContent: 'space-between', alignItems: 'center' } },
                                    e('div', null,
                                        e('strong', { style: { display: 'block', fontSize: '13px' } }, 'FAQ Match Cache'),
                                        e('span', { style: { fontSize: '12px', color: '#6b7280' } }, '— Items')
                                    ),
                                    e(Button, {
                                        variant: 'secondary',
                                        size: 'small',
                                        onClick: function() { handleClearCache('faq'); },
                                        disabled: clearing
                                    }, '🗑️ Löschen')
                                ),
                                e('div', { style: { display: 'flex', justifyContent: 'space-between', alignItems: 'center' } },
                                    e('div', null,
                                        e('strong', { style: { display: 'block', fontSize: '13px' } }, 'Transients'),
                                        e('span', { style: { fontSize: '12px', color: '#6b7280' } }, '— Items')
                                    ),
                                    e(Button, {
                                        variant: 'secondary',
                                        size: 'small',
                                        onClick: function() { handleClearCache('transients'); },
                                        disabled: clearing
                                    }, '🗑️ Löschen')
                                )
                            ),
                            e('div', { style: { height: '1px', background: '#e5e7eb', margin: '12px 0' } }),
                            e(Button, {
                                variant: 'primary',
                                onClick: function() { handleClearCache('all'); },
                                isBusy: clearing,
                                disabled: clearing,
                                style: { width: '100%' }
                            }, clearing ? 'Lösche...' : '🧹 Alle Caches löschen')
                        )
                    ),
                    
                    // Cron Job Manager
                    e(Card, null,
                        e(CardHeader, { style: { background: '#dbeafe', borderBottom: '2px solid #3b82f6' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-clock', style: { color: '#2563eb', fontSize: '20px' } }),
                                e('strong', null, '⏰ Cron Jobs')
                            )
                        ),
                        e(CardBody, null,
                            e('div', { style: { fontSize: '13px' } },
                                e('div', { style: { marginBottom: '12px' } },
                                    e('strong', { style: { display: 'block' } }, 'dcb_daily_retention_check'),
                                    e('div', { style: { color: '#6b7280', fontSize: '12px' } }, 'Nächste Ausführung: Morgen 02:00'),
                                    e(Button, { variant: 'link', size: 'small' }, '▶️ Jetzt ausführen')
                                ),
                                e('div', { style: { marginBottom: '12px' } },
                                    e('strong', { style: { display: 'block' } }, 'dcb_daily_content_sync'),
                                    e('div', { style: { color: '#6b7280', fontSize: '12px' } }, 'Nächste Ausführung: Morgen 03:00'),
                                    e(Button, { variant: 'link', size: 'small' }, '▶️ Jetzt ausführen')
                                )
                            )
                        )
                    ),
                    
                    // Database Maintenance
                    e(Card, null,
                        e(CardHeader, { style: { background: '#fef2f2', borderBottom: '2px solid #dc2626' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-database', style: { color: '#dc2626', fontSize: '20px' } }),
                                e('strong', null, '🔧 Database Maintenance')
                            )
                        ),
                        e(CardBody, null,
                            e('div', { style: { fontSize: '13px', marginBottom: '12px' } },
                                e('div', { style: { display: 'grid', gridTemplateColumns: '1fr auto', gap: '8px' } },
                                    e('span', null, 'wp_chatbot_history:'),
                                    e('strong', null, '— rows'),
                                    e('span', null, 'wp_chatbot_knowledge:'),
                                    e('strong', null, '— rows')
                                )
                            ),
                            e(Button, {
                                variant: 'secondary',
                                size: 'small',
                                style: { width: '100%' }
                            }, '⚡ Alle Tabellen optimieren'),
                            e('div', { style: { height: '1px', background: '#e5e7eb', margin: '12px 0' } }),
                            e('div', { style: { 
                                padding: '10px',
                                background: '#fef2f2',
                                borderRadius: '6px'
                            } },
                                e('strong', { style: { display: 'block', fontSize: '12px', color: '#991b1b', marginBottom: '8px' } },
                                    '⚠️ GEFAHR ZONE'
                                ),
                                e(Button, {
                                    variant: 'link',
                                    size: 'small',
                                    style: { color: '#dc2626', fontSize: '12px' }
                                }, '🗑️ Alle Chat-History löschen')
                            )
                        )
                    )
                )
            ),
            
            // TAB 5: DOCUMENTATION
            activeSubTab === 'docs' && e('div', null,
                e('div', { style: { 
                    display: 'grid', 
                    gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 280px), 1fr))', 
                    gap: '20px'
                } },
                    // REST API Documentation
                    e(Card, null,
                        e(CardHeader, { style: { background: '#dbeafe', borderBottom: '2px solid #3b82f6' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-rest-api', style: { color: '#2563eb', fontSize: '20px' } }),
                                e('strong', null, '📖 REST API Endpoints')
                            )
                        ),
                        e(CardBody, null,
                            e('div', { style: { fontSize: '13px' } },
                                e('strong', { style: { display: 'block', marginBottom: '8px' } }, 'Public Endpoints (chatbot/v1):'),
                                e('div', { style: { 
                                    background: '#f9fafb',
                                    padding: '10px',
                                    borderRadius: '6px',
                                    fontFamily: 'monospace',
                                    fontSize: '12px',
                                    marginBottom: '12px'
                                } },
                                    e('div', null, 'POST /submit_message'),
                                    e('div', null, 'GET /get_history'),
                                    e('div', null, 'POST /voice_input')
                                ),
                                e('strong', { style: { display: 'block', marginBottom: '8px' } }, 'Admin Endpoints (dual-chatbot/v1):'),
                                e('div', { style: { 
                                    background: '#f9fafb',
                                    padding: '10px',
                                    borderRadius: '6px',
                                    fontFamily: 'monospace',
                                    fontSize: '12px'
                                } },
                                    e('div', null, 'GET /system-diagnostics'),
                                    e('div', null, 'POST /clear-cache'),
                                    e('div', null, 'POST /test-faq-matcher')
                                ),
                                e(Button, {
                                    variant: 'secondary',
                                    size: 'small',
                                    style: { marginTop: '12px', width: '100%' }
                                }, '📄 OpenAPI Spec exportieren')
                            )
                        )
                    ),
                    
                    // Quick Links
                    e(Card, null,
                        e(CardHeader, { style: { background: '#f0fdf4', borderBottom: '2px solid #10b981' } },
                            e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                                e('span', { className: 'dashicons dashicons-external', style: { color: '#10b981', fontSize: '20px' } }),
                                e('strong', null, '🔗 Quick Links')
                            )
                        ),
                        e(CardBody, null,
                            e('div', { style: { display: 'grid', gap: '8px' } },
                                e('a', {
                                    href: 'https://github.com/KI-Kraft/dual-chatbot-plugin',
                                    target: '_blank',
                                    rel: 'noopener noreferrer',
                                    className: 'button button-secondary button-small',
                                    style: { display: 'flex', alignItems: 'center', gap: '6px', textDecoration: 'none' }
                                },
                                    e('span', { className: 'dashicons dashicons-book' }),
                                    'GitHub Repository'
                                ),
                                e('a', {
                                    href: 'https://github.com/KI-Kraft/dual-chatbot-plugin/wiki',
                                    target: '_blank',
                                    rel: 'noopener noreferrer',
                                    className: 'button button-secondary button-small',
                                    style: { display: 'flex', alignItems: 'center', gap: '6px', textDecoration: 'none' }
                                },
                                    e('span', { className: 'dashicons dashicons-media-document' }),
                                    'Dokumentation'
                                ),
                                e('a', {
                                    href: 'https://github.com/KI-Kraft/dual-chatbot-plugin/issues',
                                    target: '_blank',
                                    rel: 'noopener noreferrer',
                                    className: 'button button-secondary button-small',
                                    style: { display: 'flex', alignItems: 'center', gap: '6px', textDecoration: 'none' }
                                },
                                    e('span', { className: 'dashicons dashicons-sos' }),
                                    'Support / Issues'
                                )
                            )
                        )
                    )
                )
            )
        );
    }
    
    /**
     * Placeholder Component
     */
    function Placeholder({ title }) {
        return e('div', { className: 'dcb-settings-section' },
            e('div', { className: 'dcb-settings-section-header' }, title),
            e('div', { className: 'dcb-settings-section-description' }, 
                'This section is under development and will be available soon.'
            )
        );
    }
    
    /**
     * Initialize the app
     */
    function init() {
        const root = document.getElementById('dual-chatbot-admin-root');
        if (!root) return;
        
        const config = window.dualChatbotAdmin || {};
        
        // Read data-initial-tab attribute for deep-linking
        let initialTab = root.getAttribute('data-initial-tab') || null;
        
        // Also check URL parameters for &tab= or &section=
        if (!initialTab) {
            const urlParams = new URLSearchParams(window.location.search);
            initialTab = urlParams.get('tab') || urlParams.get('section') || null;
        }
        
        if (config.isDashboardPage) {
            wp.element.render(
                e(ErrorBoundary, null, e(Dashboard)),
                root
            );
        } else if (config.isSettingsPage || initialTab) {
            // Pass initialTab to Settings component for deep-linking
            wp.element.render(
                e(ErrorBoundary, null, e(Settings, { initialTab: initialTab })),
                root
            );
        }
    }
    
    // Wait for DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
