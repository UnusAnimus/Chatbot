/**
 * Dual Chatbot Admin UI Extensions
 * New React components for Legal Links, FAQ Intelligence, and Retention & Compliance
 */

/* global wp */

(function() {
    'use strict';
    
    const { createElement: e, useState, useEffect, Fragment } = wp.element;
    const { __ } = wp.i18n;
    
    const { 
        Card, 
        CardBody, 
        CardHeader,
        TextControl, 
        TextareaControl,
        CheckboxControl,
        SelectControl,
        RadioControl,
        Notice,
        Button,
        Flex,
        FlexItem,
        Spinner,
        Modal,
        __experimentalVStack: VStack,
        __experimentalHStack: HStack,
        __experimentalNumberControl: NumberControl
    } = wp.components;
    
    // Add CSS for highlight pulse animation
    if (!document.getElementById('dcb-highlight-animation')) {
        const style = document.createElement('style');
        style.id = 'dcb-highlight-animation';
        style.innerHTML = `
            @keyframes dcb-pulse {
                0% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.7); }
                50% { box-shadow: 0 0 0 10px rgba(245, 158, 11, 0); }
                100% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0); }
            }
        `;
        document.head.appendChild(style);
    }
    
    /**
     * TAB 1: Legal Links Settings
     * Manages Privacy Policy, Imprint, and Terms links with WordPress Page Picker or External URL
     * New hybrid system: Users can choose between WordPress Page (dynamic, multilingual) or External URL
     */
    window.LegalLinksSettings = function LegalLinksSettings({ settings, fieldErrors, setSettings, highlightField }) {
        const [localSettings, setLocalSettings] = useState({
            privacySourceType: settings.privacySourceType || 'wordpress',
            privacyPageId: settings.privacyPageId || 0,
            privacyUrlExternal: settings.privacyUrlExternal || '',
            imprintSourceType: settings.imprintSourceType || 'wordpress',
            imprintPageId: settings.imprintPageId || 0,
            imprintUrl: settings.imprintUrl || '',
            termsSourceType: settings.termsSourceType || 'wordpress',
            termsPageId: settings.termsPageId || 0,
            termsUrl: settings.termsUrl || ''
        });
        
        const config = window.dualChatbotAdmin || {};
        
        // Update parent settings when local settings change
        useEffect(function() {
            setSettings(Object.assign({}, settings, localSettings));
        }, [localSettings]);
        
        function handleChange(field, value) {
            setLocalSettings(Object.assign({}, localSettings, { [field]: value }));
        }
        
        // Helper to check if a legal link is properly configured
        function isConfigured(sourceType, pageId, url) {
            if (sourceType === 'wordpress') {
                return pageId && pageId > 0;
            } else {
                return url && url.length > 0;
            }
        }
        
        const privacyConfigured = isConfigured(localSettings.privacySourceType, localSettings.privacyPageId, localSettings.privacyUrlExternal);
        const imprintConfigured = isConfigured(localSettings.imprintSourceType, localSettings.imprintPageId, localSettings.imprintUrl);
        const termsConfigured = isConfigured(localSettings.termsSourceType, localSettings.termsPageId, localSettings.termsUrl);
        
        return e('div', { className: 'dcb-legal-links-settings' },
            // Info Box
            e('div', { style: {
                background: '#e7f3ff',
                border: '2px solid #0073aa',
                borderRadius: '8px',
                padding: '16px',
                marginBottom: '24px',
                display: 'flex',
                gap: '12px'
            } },
                e('span', { className: 'dashicons dashicons-admin-links', style: { 
                    fontSize: '24px', 
                    color: '#0073aa',
                    flexShrink: 0 
                } }),
                e('div', null,
                    e('strong', { style: { display: 'block', marginBottom: '4px', color: '#005177' } },
                        '🔗 Rechtliche Pflichtangaben'
                    ),
                    e('p', { style: { margin: 0, fontSize: '13px', color: '#004a6f', lineHeight: '1.5' } },
                        'Konfigurieren Sie Links zu Ihrer Datenschutzerklärung (Pflicht!), Impressum und AGB. ',
                        'Wählen Sie zwischen WordPress-Seiten (automatisch mehrsprachig, dynamisch) oder externen URLs.'
                    )
                )
            ),
            
            // Modern 3-Column Grid Layout
            e('div', { style: { 
                display: 'grid', 
                gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 280px), 1fr))', 
                gap: '20px',
                marginBottom: '24px'
            } },
                // === PRIVACY POLICY (REQUIRED) ===
                e(Card, { 
                    id: 'field-privacyUrl',
                    style: {
                        border: privacyConfigured ? '2px solid #10b981' : '2px solid #ef4444',
                        borderRadius: '8px',
                        padding: highlightField === 'privacyUrl' ? '12px' : '0',
                        background: highlightField === 'privacyUrl' ? '#fef3c7' : 'transparent',
                        animation: highlightField === 'privacyUrl' ? 'dcb-pulse 2s ease-in-out 3' : 'none',
                        transition: 'all 0.3s ease'
                    }
                },
                    e(CardHeader, { style: { 
                        background: privacyConfigured ? '#f0fdf4' : '#fef2f2',
                        borderBottom: privacyConfigured ? '2px solid #10b981' : '2px solid #ef4444'
                    } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' } },
                            e('span', { className: 'dashicons dashicons-shield', style: { 
                                color: privacyConfigured ? '#10b981' : '#ef4444',
                                fontSize: '20px' 
                            } }),
                            e('strong', null, '🔒 Datenschutzerklärung'),
                            e('span', { style: { 
                                marginLeft: 'auto', 
                                background: '#dc3232', 
                                color: '#fff', 
                                padding: '2px 8px', 
                                borderRadius: '4px', 
                                fontSize: '11px',
                                fontWeight: '600'
                            } }, 'PFLICHT')
                        )
                    ),
                    e(CardBody, null,
                        // Warning if not configured
                        !privacyConfigured && e('div', { style: {
                            background: '#fee2e2',
                            border: '1px solid #ef4444',
                            borderRadius: '6px',
                            padding: '12px',
                            marginBottom: '16px',
                            display: 'flex',
                            gap: '8px',
                            alignItems: 'flex-start'
                        } },
                            e('span', { className: 'dashicons dashicons-warning', style: { color: '#dc2626', fontSize: '20px', flexShrink: 0 } }),
                            e('div', { style: { fontSize: '13px', color: '#991b1b' } },
                                e('strong', null, 'ACHTUNG: Datenschutzerklärung nicht konfiguriert!'),
                                e('br'),
                                'Der Chatbot zeigt keinen Datenschutz-Link an. Dies ist rechtlich bedenklich (DSGVO).'
                            )
                        ),
                        
                        // Highlight hint
                        highlightField === 'privacyUrl' && e('div', { style: {
                            background: '#fef3c7',
                            border: '1px solid #f59e0b',
                            borderRadius: '6px',
                            padding: '10px',
                            marginBottom: '12px',
                            display: 'flex',
                            gap: '8px',
                            alignItems: 'center'
                        } },
                            e('span', { className: 'dashicons dashicons-lightbulb', style: { color: '#f59e0b', fontSize: '20px' } }),
                            e('div', { style: { fontSize: '13px', color: '#92400e', fontWeight: '500' } },
                                '💡 Hier können Sie die Datenschutzerklärung-URL konfigurieren!'
                            )
                        ),
                        
                        e(RadioControl, {
                            label: __('Quelle wählen', 'dual-chatbot'),
                            selected: localSettings.privacySourceType,
                            options: [
                                { label: __('📄 WordPress-Seite (empfohlen)', 'dual-chatbot'), value: 'wordpress' },
                                { label: __('🌐 Externe URL', 'dual-chatbot'), value: 'external' }
                            ],
                            onChange: function(val) { handleChange('privacySourceType', val); },
                            help: 'WordPress-Seiten sind automatisch mehrsprachig und bleiben bei Permalink-Änderungen aktuell.'
                        }),
                        
                        localSettings.privacySourceType === 'wordpress' ?
                            // Use PageSelector component from admin.js
                            (window.PageSelector ? e(window.PageSelector, {
                                label: __('WordPress-Seite auswählen', 'dual-chatbot'),
                                value: localSettings.privacyPageId,
                                onChange: function(val) { handleChange('privacyPageId', val); },
                                help: 'Wählen Sie die Seite mit Ihrer Datenschutzerklärung aus.'
                            }) : e(TextControl, {
                                label: __('WordPress Page ID', 'dual-chatbot'),
                                value: localSettings.privacyPageId,
                                onChange: function(val) { handleChange('privacyPageId', parseInt(val) || 0); },
                                type: 'number',
                                help: 'PageSelector component not available. Enter Page ID manually.'
                            }))
                        :
                            e(TextControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                                label: __('Externe URL', 'dual-chatbot'),
                                value: localSettings.privacyUrlExternal,
                                onChange: function(val) { handleChange('privacyUrlExternal', val); },
                                placeholder: 'https://ihre-domain.de/datenschutz',
                                type: 'url',
                                help: 'Vollständige URL mit http:// oder https://'
                            })
                    )
                ),
                
                // === IMPRINT (OPTIONAL) ===
                e(Card, { style: {
                    border: '2px solid #6b7280',
                    borderRadius: '8px'
                } },
                    e(CardHeader, { style: { background: '#f9fafb', borderBottom: '2px solid #6b7280' } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' } },
                            e('span', { className: 'dashicons dashicons-building', style: { color: '#6b7280', fontSize: '20px' } }),
                            e('strong', null, '🏢 Impressum'),
                            e('span', { style: { 
                                marginLeft: 'auto', 
                                background: '#46b450', 
                                color: '#fff', 
                                padding: '2px 8px', 
                                borderRadius: '4px', 
                                fontSize: '11px',
                                fontWeight: '600'
                            } }, 'OPTIONAL')
                        )
                    ),
                    e(CardBody, null,
                        e(RadioControl, {
                            label: __('Quelle wählen', 'dual-chatbot'),
                            selected: localSettings.imprintSourceType,
                            options: [
                                { label: __('📄 WordPress-Seite', 'dual-chatbot'), value: 'wordpress' },
                                { label: __('🌐 Externe URL', 'dual-chatbot'), value: 'external' }
                            ],
                            onChange: function(val) { handleChange('imprintSourceType', val); }
                        }),
                        
                        localSettings.imprintSourceType === 'wordpress' ?
                            (window.PageSelector ? e(window.PageSelector, {
                                label: __('WordPress-Seite auswählen', 'dual-chatbot'),
                                value: localSettings.imprintPageId,
                                onChange: function(val) { handleChange('imprintPageId', val); },
                                help: 'Wählen Sie die Seite mit Ihrem Impressum aus.'
                            }) : e(TextControl, {
                                label: __('WordPress Page ID', 'dual-chatbot'),
                                value: localSettings.imprintPageId,
                                onChange: function(val) { handleChange('imprintPageId', parseInt(val) || 0); },
                                type: 'number'
                            }))
                        :
                            e(TextControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                                label: __('Externe URL', 'dual-chatbot'),
                                value: localSettings.imprintUrl,
                                onChange: function(val) { handleChange('imprintUrl', val); },
                                placeholder: 'https://ihre-domain.de/impressum',
                                type: 'url'
                            })
                    )
                ),
                
                // === TERMS OF SERVICE (OPTIONAL) ===
                e(Card, { style: {
                    border: '2px solid #6b7280',
                    borderRadius: '8px'
                } },
                    e(CardHeader, { style: { background: '#f9fafb', borderBottom: '2px solid #6b7280' } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' } },
                            e('span', { className: 'dashicons dashicons-media-text', style: { color: '#6b7280', fontSize: '20px' } }),
                            e('strong', null, '📋 AGB'),
                            e('span', { style: { 
                                marginLeft: 'auto', 
                                background: '#46b450', 
                                color: '#fff', 
                                padding: '2px 8px', 
                                borderRadius: '4px', 
                                fontSize: '11px',
                                fontWeight: '600'
                            } }, 'OPTIONAL')
                        )
                    ),
                    e(CardBody, null,
                        e(RadioControl, {
                            label: __('Quelle wählen', 'dual-chatbot'),
                            selected: localSettings.termsSourceType,
                            options: [
                                { label: __('📄 WordPress-Seite', 'dual-chatbot'), value: 'wordpress' },
                                { label: __('🌐 Externe URL', 'dual-chatbot'), value: 'external' }
                            ],
                            onChange: function(val) { handleChange('termsSourceType', val); }
                        }),
                        
                        localSettings.termsSourceType === 'wordpress' ?
                            (window.PageSelector ? e(window.PageSelector, {
                                label: __('WordPress-Seite auswählen', 'dual-chatbot'),
                                value: localSettings.termsPageId,
                                onChange: function(val) { handleChange('termsPageId', val); },
                                help: 'Wählen Sie die Seite mit Ihren AGB aus.'
                            }) : e(TextControl, {
                                label: __('WordPress Page ID', 'dual-chatbot'),
                                value: localSettings.termsPageId,
                                onChange: function(val) { handleChange('termsPageId', parseInt(val) || 0); },
                                type: 'number'
                            }))
                        :
                            e(TextControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                                label: __('Externe URL', 'dual-chatbot'),
                                value: localSettings.termsUrl,
                                onChange: function(val) { handleChange('termsUrl', val); },
                                placeholder: 'https://ihre-domain.de/agb',
                                type: 'url'
                            })
                    )
                )
            ), // END Grid Container
            
            // Status Summary Bar
            e('div', { style: {
                background: '#f9fafb',
                border: '1px solid #e5e7eb',
                borderRadius: '8px',
                padding: '16px',
                marginBottom: '24px',
                display: 'flex',
                gap: '24px',
                flexWrap: 'wrap',
                alignItems: 'center'
            } },
                e('strong', { style: { color: '#374151' } }, 'Status:'),
                e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                    e('span', { style: { 
                        width: '12px', 
                        height: '12px', 
                        borderRadius: '50%', 
                        background: privacyConfigured ? '#10b981' : '#ef4444' 
                    } }),
                    e('span', { style: { fontSize: '14px' } },
                        'Datenschutz: ' + (privacyConfigured ? '✅ Konfiguriert' : '❌ Nicht konfiguriert')
                    )
                ),
                e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                    e('span', { style: { 
                        width: '12px', 
                        height: '12px', 
                        borderRadius: '50%', 
                        background: imprintConfigured ? '#10b981' : '#9ca3af' 
                    } }),
                    e('span', { style: { fontSize: '14px' } },
                        'Impressum: ' + (imprintConfigured ? '✅ Konfiguriert' : '⚪ Optional')
                    )
                ),
                e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                    e('span', { style: { 
                        width: '12px', 
                        height: '12px', 
                        borderRadius: '50%', 
                        background: termsConfigured ? '#10b981' : '#9ca3af' 
                    } }),
                    e('span', { style: { fontSize: '14px' } },
                        'AGB: ' + (termsConfigured ? '✅ Konfiguriert' : '⚪ Optional')
                    )
                )
            )
        );
    };
    
    /**
     * TAB 2: FAQ Intelligence Dashboard
     * Monitors FAQ matching performance and provides analytics
     */
    window.FAQIntelligenceDashboard = function FAQIntelligenceDashboard() {
        const [stats, setStats] = useState(null);
        const [loading, setLoading] = useState(true);
        const [retraining, setRetraining] = useState(false);
        const [syncing, setSyncing] = useState(false);
        const [notice, setNotice] = useState(null);
        
        const config = window.dualChatbotAdmin || {};
        
        // Load FAQ stats
        useEffect(function() {
            loadStats();
        }, []);
        
        function loadStats() {
            setLoading(true);
            wp.apiFetch({
                path: '/dual-chatbot/v1/faq/stats?days=30',
                method: 'GET',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(data) {
                setStats(data);
                setLoading(false);
            }).catch(function(error) {
                console.error('Failed to load FAQ stats:', error);
                console.error('Error details:', {
                    message: error.message,
                    code: error.code,
                    data: error.data,
                    status: error.status
                });
                setNotice({ 
                    type: 'warning', 
                    message: __('FAQ Intelligence System noch nicht initialisiert. Bitte führen Sie zuerst die Datenbank-Migration aus.', 'dual-chatbot') 
                });
                setLoading(false);
                // Set empty stats to avoid UI crash
                setStats({
                    total_faqs: 0,
                    avg_match_rate: 0,
                    total_usage: 0,
                    top_faqs: []
                });
            });
        }
        
        function handleRetrain() {
            if (!confirm(__('Embeddings neu trainieren? Dies kann mehrere Minuten dauern.', 'dual-chatbot'))) {
                return;
            }
            
            setRetraining(true);
            setNotice(null);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/faq/retrain',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(data) {
                setRetraining(false);
                setNotice({ type: 'success', message: data.message || __('Embeddings successfully retrained!', 'dual-chatbot') });
                loadStats();
            }).catch(function(error) {
                setRetraining(false);
                setNotice({ type: 'error', message: __('Error: ', 'dual-chatbot') + error.message });
            });
        }
        
        function handleSync() {
            setSyncing(true);
            setNotice(null);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/content/sync',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(data) {
                setSyncing(false);
                setNotice({ type: 'success', message: data.message || __('Content synchronized!', 'dual-chatbot') });
                loadStats();
            }).catch(function(error) {
                setSyncing(false);
                setNotice({ type: 'error', message: __('Error: ', 'dual-chatbot') + error.message });
            });
        }
        
        function getSuccessRateColor(rate) {
            if (rate >= 80) return '#22c55e'; // Green
            if (rate >= 60) return '#f59e0b'; // Orange
            return '#ef4444'; // Red
        }
        
        if (loading) {
            return e('div', { style: { padding: '40px', textAlign: 'center' } },
                e(Spinner)
            );
        }
        
        if (!stats) {
            return e(Notice, { status: 'error' }, __('No FAQ data available', 'dual-chatbot'));
        }
        
        return e('div', { className: 'dcb-faq-intelligence' },
            // Info Box explaining FAQ Intelligence
            e(Card, { size: 'small', style: { marginBottom: '24px', backgroundColor: '#f0f9ff', borderLeft: '4px solid #3b82f6' } },
                e(CardBody, null,
                    e('h4', { style: { marginTop: 0, display: 'flex', alignItems: 'center', gap: '8px' } },
                        e('span', { className: 'dashicons dashicons-lightbulb', style: { color: '#3b82f6' } }),
                        __('Wie FAQ Intelligence funktioniert', 'dual-chatbot')
                    ),
                    e('p', { style: { marginBottom: '12px' } },
                        __('Das FAQ Intelligence System lernt automatisch aus Chatbot-Gesprächen und liefert Sofortantworten ohne teure GPT-Anfragen.', 'dual-chatbot')
                    ),
                    e('div', { style: { display: 'grid', gridTemplateColumns: window.innerWidth < 600 ? '1fr' : '1fr 1fr', gap: '16px' } },
                        e('div', null,
                            e('strong', { style: { color: '#3b82f6' } }, '🎯 5 Matching-Strategien:'),
                            e('ol', { style: { marginTop: '8px', paddingLeft: '20px', fontSize: '13px' } },
                                e('li', null, __('Exact Match - Wörtliche Übereinstimmung', 'dual-chatbot')),
                                e('li', null, __('Semantic Match - KI-Vektoren (Embeddings)', 'dual-chatbot')),
                                e('li', null, __('Fuzzy Match - Ähnliche Schreibweisen', 'dual-chatbot')),
                                e('li', null, __('Context Match - Thematische Nähe', 'dual-chatbot')),
                                e('li', null, __('RAG Fallback - Dokumenten-Suche', 'dual-chatbot'))
                            )
                        ),
                        e('div', null,
                            e('strong', { style: { color: '#22c55e' } }, '💰 Vorteile:'),
                            e('ul', { style: { marginTop: '8px', paddingLeft: '20px', fontSize: '13px' } },
                                e('li', null, __('90% weniger API-Kosten', 'dual-chatbot')),
                                e('li', null, __('5-50ms statt 2-5 Sekunden', 'dual-chatbot')),
                                e('li', null, __('Automatisches Lernen aus Gesprächen', 'dual-chatbot')),
                                e('li', null, __('User-Feedback für kontinuierliche Verbesserung', 'dual-chatbot'))
                            )
                        )
                    )
                )
            ),
            
            notice && e(Notice, {
                status: notice.type,
                onRemove: function() { setNotice(null); }
            }, notice.message),
            
            // Metrics Overview
            e('div', { style: { display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(250px, 1fr))', gap: '16px', marginBottom: '24px' } },
                // FAQs Indexed
                e(Card, null,
                    e(CardBody, null,
                        e('div', { style: { fontSize: '32px', fontWeight: 'bold', color: '#3b82f6' } }, stats.total_faqs || 0),
                        e('div', { style: { fontSize: '14px', color: '#666', marginTop: '4px' } }, 
                            __('FAQs indexiert', 'dual-chatbot')
                        )
                    )
                ),
                
                // Average Match Rate
                e(Card, null,
                    e(CardBody, null,
                        e('div', { style: { fontSize: '32px', fontWeight: 'bold', color: '#22c55e' } }, 
                            (stats.avg_match_rate || 0).toFixed(1) + '%'
                        ),
                        e('div', { style: { fontSize: '14px', color: '#666', marginTop: '4px' } }, 
                            __('Durchschn. Match Rate', 'dual-chatbot')
                        )
                    )
                ),
                
                // Usage (30 days)
                e(Card, null,
                    e(CardBody, null,
                        e('div', { style: { fontSize: '32px', fontWeight: 'bold', color: '#9333ea' } }, stats.total_usage || 0),
                        e('div', { style: { fontSize: '14px', color: '#666', marginTop: '4px' } }, 
                            __('Verwendungen (30 Tage)', 'dual-chatbot')
                        )
                    )
                )
            ),
            
            // Top 10 FAQs Table
            e(Card, { style: { marginBottom: '24px' } },
                e(CardHeader, null,
                    e('h2', { style: { margin: 0 } }, __('Top 10 FAQs', 'dual-chatbot'))
                ),
                e(CardBody, null,
                    stats.top_faqs && stats.top_faqs.length > 0 ?
                        e('table', { className: 'wp-list-table widefat fixed striped', style: { marginTop: '16px' } },
                            e('thead', null,
                                e('tr', null,
                                    e('th', { style: { width: '50%' } }, __('Frage', 'dual-chatbot')),
                                    e('th', { style: { width: '20%', textAlign: 'center' } }, __('Verwendungen', 'dual-chatbot')),
                                    e('th', { style: { width: '30%', textAlign: 'center' } }, __('Erfolgsrate', 'dual-chatbot'))
                                )
                            ),
                            e('tbody', null,
                                stats.top_faqs.map(function(faq, index) {
                                    return e('tr', { key: faq.id || index },
                                        e('td', null, faq.question),
                                        e('td', { style: { textAlign: 'center', fontWeight: 'bold' } }, faq.usage_count),
                                        e('td', { style: { textAlign: 'center' } },
                                            e('span', { 
                                                style: { 
                                                    display: 'inline-block',
                                                    padding: '4px 12px',
                                                    borderRadius: '12px',
                                                    fontWeight: 'bold',
                                                    color: '#fff',
                                                    backgroundColor: getSuccessRateColor(faq.success_rate)
                                                }
                                            }, (faq.success_rate || 0).toFixed(0) + '%')
                                        )
                                    );
                                })
                            )
                        ) :
                        e('p', { style: { textAlign: 'center', color: '#666', padding: '24px' } },
                            __('Noch keine FAQ-Daten verfügbar', 'dual-chatbot')
                        )
                )
            ),
            
            // Content Health (Future Feature)
            e(Card, { style: { marginBottom: '24px' } },
                e(CardHeader, null,
                    e('h2', { style: { margin: 0 } }, __('Verbesserungsvorschläge', 'dual-chatbot'))
                ),
                e(CardBody, null,
                    e('p', { style: { color: '#666' } },
                        __('Diese Funktion wird bald verfügbar sein und zeigt FAQs mit niedriger Zufriedenheit sowie Wissenslücken an.', 'dual-chatbot')
                    )
                )
            ),
            
            // Actions
            e(Card, null,
                e(CardHeader, null,
                    e('h2', { style: { margin: 0 } }, __('Aktionen', 'dual-chatbot'))
                ),
                e(CardBody, null,
                    e('div', { style: { display: 'flex', gap: '12px', flexWrap: 'wrap' } },
                        e(Button, {
                            variant: 'primary',
                            onClick: handleRetrain,
                            isBusy: retraining,
                            disabled: retraining
                        }, retraining ? __('Training läuft…', 'dual-chatbot') : __('Embeddings neu trainieren', 'dual-chatbot')),
                        
                        e(Button, {
                            variant: 'secondary',
                            onClick: handleSync,
                            isBusy: syncing,
                            disabled: syncing
                        }, syncing ? __('Synchronisierung läuft…', 'dual-chatbot') : __('WordPress-Content synchronisieren', 'dual-chatbot')),
                        
                        e(Button, {
                            variant: 'tertiary',
                            disabled: true
                        }, __('FAQ-Datenbank exportieren (Bald verfügbar)', 'dual-chatbot'))
                    )
                )
            )
        );
    };
    
    /**
     * TAB 3: Retention & Compliance Dashboard
     * Manages data retention policies and generates compliance reports
     */
    window.RetentionComplianceDashboard = function RetentionComplianceDashboard() {
        const [overview, setOverview] = useState(null);
        const [report, setReport] = useState(null);
        const [loading, setLoading] = useState(true);
        const [generating, setGenerating] = useState(false);
        const [dateRange, setDateRange] = useState({
            start: new Date(Date.now() - 30 * 24 * 60 * 60 * 1000).toISOString().split('T')[0],
            end: new Date().toISOString().split('T')[0]
        });
        const [notice, setNotice] = useState(null);
        
        const config = window.dualChatbotAdmin || {};
        
        // Load retention overview
        useEffect(function() {
            loadOverview();
        }, []);
        
        function loadOverview() {
            setLoading(true);
            wp.apiFetch({
                path: '/dual-chatbot/v1/retention',
                method: 'GET',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(data) {
                setOverview(data);
                setLoading(false);
            }).catch(function(error) {
                console.error('Failed to load retention overview:', error);
                console.error('Error details:', {
                    message: error.message,
                    code: error.code,
                    data: error.data,
                    status: error.status
                });
                setNotice({ 
                    type: 'warning', 
                    message: __('Retention System noch nicht initialisiert. Bitte führen Sie zuerst die Datenbank-Migration aus.', 'dual-chatbot') 
                });
                setLoading(false);
                // Set empty overview to avoid UI crash
                setOverview({
                    total_records: 0,
                    active_policies: 0,
                    legal_holds: 0,
                    scheduled_deletions: 0,
                    deletions_this_month: 0,
                    by_category: {}
                });
            });
        }
        
        function generateReport() {
            setGenerating(true);
            setNotice(null);
            
            const path = '/chatbot/v1/retention/report?start_date=' + dateRange.start + '&end_date=' + dateRange.end;
            
            wp.apiFetch({
                path: path,
                method: 'GET',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(data) {
                setReport(data);
                setGenerating(false);
                setNotice({ type: 'success', message: __('Report generated successfully!', 'dual-chatbot') });
            }).catch(function(error) {
                setGenerating(false);
                setNotice({ type: 'error', message: __('Error generating report: ', 'dual-chatbot') + error.message });
            });
        }
        
        function getCategoryLabel(slug) {
            const labels = {
                'accounting': __('Buchhaltung (7 Jahre)', 'dual-chatbot'),
                'legal': __('Rechtlich (3 Jahre)', 'dual-chatbot'),
                'operational_member': __('Mitglieder (210 Tage)', 'dual-chatbot'),
                'operational_guest': __('Gäste (30 Tage)', 'dual-chatbot'),
                'operational': __('Operativ (90 Tage)', 'dual-chatbot'),
                'temporary': __('Temporär (7 Tage)', 'dual-chatbot')
            };
            return labels[slug] || slug;
        }
        
        if (loading) {
            return e('div', { style: { padding: '40px', textAlign: 'center' } },
                e(Spinner)
            );
        }
        
        if (!overview) {
            return e(Notice, { status: 'error' }, __('No retention data available', 'dual-chatbot'));
        }
        
        return e('div', { className: 'dcb-section-container dcb-retention-compliance' },
            notice && e(Notice, {
                status: notice.type,
                onRemove: function() { setNotice(null); }
            }, notice.message),
            
            // Compliance Overview (3 Key Metrics - Optimized Layout)
            e('div', { className: 'dcb-grid-3col-responsive', style: { gap: '20px', marginBottom: '24px' } },
                e(Card, null,
                    e(CardHeader, { style: { background: '#dbeafe', borderBottom: '2px solid #3b82f6', padding: '12px' } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                            e('span', { className: 'dashicons dashicons-database', style: { color: '#2563eb', fontSize: '20px' } }),
                            e('strong', { style: { fontSize: '14px' } }, 'Datensätze')
                        )
                    ),
                    e(CardBody, null,
                        e('div', { style: { fontSize: '36px', fontWeight: 'bold', color: '#3b82f6', marginBottom: '8px' } }, overview.total_records || 0),
                        e('div', { className: 'dcb-grid-2col-responsive', style: { fontSize: '13px', color: '#6b7280', gap: '8px' } },
                            e('div', null,
                                e('span', { style: { display: 'block', fontSize: '11px', color: '#9ca3af' } }, 'Aktive Policies'),
                                e('strong', { style: { fontSize: '16px', color: '#22c55e' } }, overview.active_policies || 0)
                            ),
                            e('div', null,
                                e('span', { style: { display: 'block', fontSize: '11px', color: '#9ca3af' } }, 'Legal Holds'),
                                e('strong', { style: { fontSize: '16px', color: '#f59e0b' } }, overview.legal_holds || 0)
                            )
                        ),
                        (overview.total_records === 0 || !overview.total_records) && e('div', { style: {
                            marginTop: '12px',
                            padding: '8px',
                            background: '#f0f9ff',
                            borderRadius: '6px',
                            fontSize: '12px',
                            color: '#0369a1'
                        } },
                            '💡 Noch keine Chat-Daten vorhanden. Historie wird automatisch nach konfigurierten Regeln aufbewahrt.'
                        )
                    )
                ),
                
                e(Card, null,
                    e(CardHeader, { style: { background: '#fee2e2', borderBottom: '2px solid #ef4444', padding: '12px' } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                            e('span', { className: 'dashicons dashicons-trash', style: { color: '#dc2626', fontSize: '20px' } }),
                            e('strong', { style: { fontSize: '14px' } }, 'Anstehende Löschungen')
                        )
                    ),
                    e(CardBody, null,
                        e('div', { style: { fontSize: '36px', fontWeight: 'bold', color: '#ef4444', marginBottom: '8px' } }, overview.scheduled_deletions || 0),
                        e('div', { style: { fontSize: '12px', color: '#6b7280' } },
                            'Werden in den nächsten 7 Tagen automatisch gelöscht'
                        ),
                        (overview.scheduled_deletions > 0) && e('div', { style: {
                            marginTop: '12px',
                            padding: '8px',
                            background: '#fef2f2',
                            borderRadius: '6px',
                            fontSize: '11px',
                            color: '#991b1b'
                        } },
                            '⚠️ Löschungen erfolgen täglich um 02:00 Uhr'
                        )
                    )
                ),
                
                e(Card, null,
                    e(CardHeader, { style: { background: '#f3e8ff', borderBottom: '2px solid #9333ea', padding: '12px' } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                            e('span', { className: 'dashicons dashicons-chart-line', style: { color: '#7c3aed', fontSize: '20px' } }),
                            e('strong', { style: { fontSize: '14px' } }, 'Diesen Monat')
                        )
                    ),
                    e(CardBody, null,
                        e('div', { style: { fontSize: '36px', fontWeight: 'bold', color: '#9333ea', marginBottom: '8px' } }, overview.deletions_this_month || 0),
                        e('div', { style: { fontSize: '12px', color: '#6b7280' } },
                            'Datensätze regelkonform gelöscht'
                        ),
                        e('div', { style: {
                            marginTop: '12px',
                            padding: '8px',
                            background: '#faf5ff',
                            borderRadius: '6px',
                            fontSize: '11px',
                            color: '#6b21a8'
                        } },
                            '✅ Automatische DSGVO-Compliance'
                        )
                    )
                )
            ),
            
            // Report Generator - Enhanced with Format Options
            e(Card, { style: { marginBottom: '24px' } },
                e(CardHeader, { style: { background: '#f0fdf4', borderBottom: '2px solid #10b981' } },
                    e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                        e('span', { className: 'dashicons dashicons-media-spreadsheet', style: { color: '#10b981', fontSize: '20px' } }),
                        e('strong', null, __('Compliance-Bericht generieren', 'dual-chatbot'))
                    )
                ),
                e(CardBody, null,
                    e('div', { style: { marginBottom: '16px' } },
                        e('p', { style: { margin: 0, fontSize: '13px', color: '#6b7280' } },
                            'Erstellen Sie einen detaillierten Bericht über gelöschte Daten, Legal Holds und Compliance-Status für den gewählten Zeitraum.'
                        )
                    ),
                    e('div', { className: 'dcb-report-generator-grid', style: { display: 'grid', gridTemplateColumns: '1fr 1fr auto', gap: '12px', alignItems: 'end', marginBottom: '16px' } },
                        e('div', null,
                            e('label', { style: { display: 'block', marginBottom: '6px', fontWeight: '600', fontSize: '13px' } }, 
                                '📅 Von'
                            ),
                            e('input', {
                                type: 'date',
                                value: dateRange.start,
                                onChange: function(evt) {
                                    setDateRange(Object.assign({}, dateRange, { start: evt.target.value }));
                                },
                                style: { width: '100%', padding: '8px', border: '1px solid #d1d5db', borderRadius: '4px' }
                            })
                        ),
                        e('div', null,
                            e('label', { style: { display: 'block', marginBottom: '6px', fontWeight: '600', fontSize: '13px' } }, 
                                '📅 Bis'
                            ),
                            e('input', {
                                type: 'date',
                                value: dateRange.end,
                                onChange: function(evt) {
                                    setDateRange(Object.assign({}, dateRange, { end: evt.target.value }));
                                },
                                style: { width: '100%', padding: '8px', border: '1px solid #d1d5db', borderRadius: '4px' }
                            })
                        ),
                        e(Button, {
                            variant: 'primary',
                            onClick: generateReport,
                            isBusy: generating,
                            disabled: generating,
                            style: { height: '40px' }
                        }, generating ? '⏳ Generiere...' : '📊 Bericht generieren')
                    ),
                    
                    report && e('div', { style: { marginTop: '24px', padding: '16px', backgroundColor: '#f9fafb', borderRadius: '8px' } },
                        e('h3', { style: { marginTop: 0 } }, __('Zusammenfassung', 'dual-chatbot')),
                        e('ul', { style: { listStyle: 'none', padding: 0 } },
                            e('li', null, __('Total: ', 'dual-chatbot') + (report.summary.total || 0)),
                            e('li', null, __('Aktiv: ', 'dual-chatbot') + (report.summary.active || 0)),
                            e('li', null, __('Abgelaufen: ', 'dual-chatbot') + (report.summary.expired || 0)),
                            e('li', null, __('Legal Holds: ', 'dual-chatbot') + (report.summary.legal_holds || 0)),
                            e('li', null, __('Compliance-Score: ', 'dual-chatbot') + (report.compliance_score || 0) + '/100')
                        ),
                        
                        report.breakdown && e(Fragment, null,
                            e('h3', null, __('Breakdown nach Kategorie', 'dual-chatbot')),
                            e('table', { className: 'wp-list-table widefat fixed striped' },
                                e('thead', null,
                                    e('tr', null,
                                        e('th', null, __('Kategorie', 'dual-chatbot')),
                                        e('th', { style: { textAlign: 'center' } }, __('Gesamt', 'dual-chatbot')),
                                        e('th', { style: { textAlign: 'center' } }, __('Aktiv', 'dual-chatbot')),
                                        e('th', { style: { textAlign: 'center' } }, __('Abgelaufen', 'dual-chatbot'))
                                    )
                                ),
                                e('tbody', null,
                                    Object.keys(report.breakdown).map(function(category) {
                                        const data = report.breakdown[category];
                                        return e('tr', { key: category },
                                            e('td', null, getCategoryLabel(category)),
                                            e('td', { style: { textAlign: 'center' } }, data.total || 0),
                                            e('td', { style: { textAlign: 'center' } }, data.active || 0),
                                            e('td', { style: { textAlign: 'center' } }, data.expired || 0)
                                        );
                                    })
                                )
                            )
                        )
                    )
                )
            ),
            
            // Retention Periods Table
            e(Card, { style: { marginBottom: '24px' } },
                e(CardHeader, { style: { background: '#f0fdf4', borderBottom: '2px solid #10b981' } },
                    e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                        e('span', { className: 'dashicons dashicons-calendar-alt', style: { color: '#10b981', fontSize: '20px' } }),
                        e('strong', null, __('Aufbewahrungsfristen', 'dual-chatbot'))
                    )
                ),
                e(CardBody, null,
                    (overview.total_records === 0 || !overview.total_records) && e('div', { style: {
                        marginBottom: '16px',
                        padding: '12px',
                        background: '#f0f9ff',
                        border: '1px solid #bae6fd',
                        borderRadius: '6px',
                        fontSize: '13px',
                        color: '#0369a1'
                    } },
                        e('div', { style: { display: 'flex', gap: '8px' } },
                            e('span', { className: 'dashicons dashicons-info', style: { fontSize: '18px', flexShrink: 0 } }),
                            e('div', null,
                                e('strong', { style: { display: 'block', marginBottom: '4px' } }, '💡 Info: Keine Datensätze vorhanden'),
                                e('span', null, 'Die Tabelle zeigt die konfigurierten Aufbewahrungsfristen. Sobald Chat-Nachrichten gespeichert werden, werden diese automatisch den entsprechenden Kategorien zugeordnet und nach Ablauf der Frist gelöscht.')
                            )
                        )
                    ),
                    e('table', { className: 'wp-list-table widefat fixed striped dcb-retention-table' },
                        e('thead', null,
                            e('tr', null,
                                e('th', null, __('Kategorie', 'dual-chatbot')),
                                e('th', { style: { textAlign: 'center' } }, __('Frist', 'dual-chatbot')),
                                e('th', { style: { textAlign: 'center' } }, __('Rechtsgrundlage', 'dual-chatbot')),
                                e('th', { style: { textAlign: 'center' } }, __('Datensätze', 'dual-chatbot'))
                            )
                        ),
                        e('tbody', null,
                            e('tr', null,
                                e('td', null, __('Buchhaltung', 'dual-chatbot')),
                                e('td', { style: { textAlign: 'center' } }, '7 Jahre'),
                                e('td', { style: { textAlign: 'center' } }, '§132 BAO'),
                                e('td', { style: { textAlign: 'center' } }, overview.by_category?.accounting || 0)
                            ),
                            e('tr', null,
                                e('td', null, __('Rechtlich', 'dual-chatbot')),
                                e('td', { style: { textAlign: 'center' } }, '3 Jahre'),
                                e('td', { style: { textAlign: 'center' } }, '§1486 ABGB'),
                                e('td', { style: { textAlign: 'center' } }, overview.by_category?.legal || 0)
                            ),
                            e('tr', null,
                                e('td', null, __('Mitglieder', 'dual-chatbot')),
                                e('td', { style: { textAlign: 'center' } }, '210 Tage'),
                                e('td', { style: { textAlign: 'center' } }, 'DSGVO'),
                                e('td', { style: { textAlign: 'center' } }, overview.by_category?.operational_member || 0)
                            ),
                            e('tr', null,
                                e('td', null, __('Gäste', 'dual-chatbot')),
                                e('td', { style: { textAlign: 'center' } }, '30 Tage'),
                                e('td', { style: { textAlign: 'center' } }, 'DSGVO'),
                                e('td', { style: { textAlign: 'center' } }, overview.by_category?.operational_guest || 0)
                            ),
                            e('tr', null,
                                e('td', null, __('Operativ', 'dual-chatbot')),
                                e('td', { style: { textAlign: 'center' } }, '90 Tage'),
                                e('td', { style: { textAlign: 'center' } }, 'DSGVO'),
                                e('td', { style: { textAlign: 'center' } }, overview.by_category?.operational || 0)
                            ),
                            e('tr', null,
                                e('td', null, __('Temporär', 'dual-chatbot')),
                                e('td', { style: { textAlign: 'center' } }, '7 Tage'),
                                e('td', { style: { textAlign: 'center' } }, 'DSGVO'),
                                e('td', { style: { textAlign: 'center' } }, overview.by_category?.temporary || 0)
                            )
                        )
                    )
                )
            ),
            
            // Future Features Grid (Legal Hold + Audit Log)
            e('div', { className: 'dcb-grid-2col-responsive', style: { gap: '20px' } },
                // Legal Hold Management (Future Feature)
                e(Card, null,
                    e(CardHeader, { style: { background: '#fef3c7', borderBottom: '2px solid #f59e0b' } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                            e('span', { className: 'dashicons dashicons-lock', style: { color: '#d97706', fontSize: '20px' } }),
                            e('strong', null, __('Legal Hold Verwaltung', 'dual-chatbot'))
                        )
                    ),
                    e(CardBody, null,
                        e('div', { style: {
                            padding: '16px',
                            background: '#fffbeb',
                            border: '1px solid #fde68a',
                            borderRadius: '6px',
                            textAlign: 'center'
                        } },
                            e('span', { className: 'dashicons dashicons-hammer', style: { fontSize: '48px', color: '#f59e0b', opacity: 0.3 } }),
                            e('h3', { style: { margin: '12px 0 8px', color: '#92400e' } }, '🚧 In Entwicklung'),
                            e('p', { style: { margin: 0, color: '#78350f', fontSize: '13px', lineHeight: '1.5' } },
                                'Diese Funktion wird in Kürze verfügbar sein und ermöglicht das Einfrieren von Daten bei laufenden Rechtsstreitigkeiten oder behördlichen Anfragen.'
                            )
                        )
                    )
                ),
                
                // Audit Log (Future Feature)
                e(Card, null,
                    e(CardHeader, { style: { background: '#f3e8ff', borderBottom: '2px solid #a855f7' } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                            e('span', { className: 'dashicons dashicons-list-view', style: { color: '#9333ea', fontSize: '20px' } }),
                            e('strong', null, __('Audit-Log', 'dual-chatbot'))
                        )
                    ),
                    e(CardBody, null,
                        e('div', { style: {
                            padding: '16px',
                            background: '#faf5ff',
                            border: '1px solid #e9d5ff',
                            borderRadius: '6px',
                            textAlign: 'center'
                        } },
                            e('span', { className: 'dashicons dashicons-visibility', style: { fontSize: '48px', color: '#9333ea', opacity: 0.3 } }),
                            e('h3', { style: { margin: '12px 0 8px', color: '#6b21a8' } }, '🚧 In Entwicklung'),
                            e('p', { style: { margin: 0, color: '#7e22ce', fontSize: '13px', lineHeight: '1.5' } },
                                'Diese Funktion wird in Kürze verfügbar sein und zeigt die letzten 100 Compliance-Aktionen an (Löschungen, Legal Holds, Policy-Änderungen).'
                            )
                        )
                    )
                )
            )
        );
    };
    
})();
