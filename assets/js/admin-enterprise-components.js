/**
 * Admin UI Components for Enterprise Features
 * 
 * Diese Datei enthält alle neuen React-Komponenten für:
 * - Legal Links Tab
 * - FAQ Intelligence Dashboard
 * - Compliance Dashboard
 * - Erweiterte Datenschutz-Features
 * - Erweiterte Wissensbasis-Features
 * 
 * Integration in admin.js durch Import oder direktes Einfügen.
 * 
 * @package DualChatbot
 * @since 1.1.0
 */

/* global wp */

(function() {
    'use strict';
    
    const { createElement: e, useState, useEffect, Fragment } = wp.element;
    const { __ } = wp.i18n;
    const { 
        Card, CardBody, CardHeader, TextControl, SelectControl, 
        CheckboxControl, Button, Notice, Spinner, RadioControl,
        __experimentalHStack: HStack,
        __experimentalVStack: VStack
    } = wp.components;
    
    // ========================================================================
    // 1. LEGAL LINKS TAB COMPONENT
    // ========================================================================
    
    /**
     * Legal Links Management Tab
     * 
     * Features:
     * - Datenschutzerklärung (Pflicht): External URL oder WordPress-Seite
     * - Impressum (Optional): External URL oder WordPress-Seite mit Toggle
     * - AGB (Optional): External URL oder WordPress-Seite mit Toggle
     * - Live-Preview-Button
     * - Automatische Permalink-Auflösung
     */
    function LegalLinksTab({ config }) {
        const [settings, setSettings] = useState({
            privacy_type: 'external', // 'external' oder 'page'
            privacy_url: '',
            privacy_page_id: '',
            imprint_enabled: false,
            imprint_type: 'external',
            imprint_url: '',
            imprint_page_id: '',
            tos_enabled: false,
            tos_type: 'external',
            tos_url: '',
            tos_page_id: ''
        });
        
        const [pages, setPages] = useState([]);
        const [loading, setLoading] = useState(true);
        const [saving, setSaving] = useState(false);
        const [notice, setNotice] = useState(null);
        
        // Load WordPress pages and current settings
        useEffect(function() {
            Promise.all([
                wp.apiFetch({ path: '/dual-chatbot/v1/pages', headers: { 'X-WP-Nonce': config.nonce } }),
                wp.apiFetch({ path: '/dual-chatbot/v1/legal-links', headers: { 'X-WP-Nonce': config.nonce } })
            ]).then(function(results) {
                setPages(results[0].pages || []);
                setSettings(results[1] || settings);
                setLoading(false);
            }).catch(function(err) {
                console.error('Error loading legal links:', err);
                setNotice({ type: 'error', message: 'Fehler beim Laden der Einstellungen' });
                setLoading(false);
            });
        }, []);
        
        function handleSave() {
            setSaving(true);
            setNotice(null);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/legal-links',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce },
                data: settings
            }).then(function(response) {
                setSaving(false);
                setNotice({ type: 'success', message: 'Rechtliche Links gespeichert!' });
                setTimeout(function() { setNotice(null); }, 3000);
            }).catch(function(err) {
                setSaving(false);
                setNotice({ type: 'error', message: 'Fehler beim Speichern: ' + (err.message || 'Unbekannter Fehler') });
            });
        }
        
        function handlePreview(type) {
            let url = '';
            const typeKey = type === 'privacy' ? 'privacy' : type;
            
            if (settings[typeKey + '_type'] === 'page' && settings[typeKey + '_page_id']) {
                const page = pages.find(function(p) { return p.id === parseInt(settings[typeKey + '_page_id']); });
                if (page) url = page.link;
            } else {
                url = settings[typeKey + '_url'];
            }
            
            if (url) {
                window.open(url, '_blank');
            } else {
                alert('Keine URL konfiguriert');
            }
        }
        
        function updateSetting(key, value) {
            setSettings(function(prev) {
                const updated = Object.assign({}, prev);
                updated[key] = value;
                return updated;
            });
        }
        
        if (loading) {
            return e('div', { style: { padding: '40px', textAlign: 'center' } },
                e(Spinner),
                e('p', { style: { marginTop: '16px' } }, 'Lade Einstellungen...')
            );
        }
        
        return e('div', { className: 'dcb-legal-links-tab' },
            e('div', { style: { marginBottom: '32px' } },
                e('h2', { style: { fontSize: '22px', marginBottom: '8px' } }, 'Rechtliche Links'),
                e('p', { style: { color: '#6b7280', marginTop: 0 } }, 
                    'Verwalten Sie alle rechtlichen Links, die im Chatbot-Footer angezeigt werden. Diese Links werden automatisch als Permalinks aufgelöst.'
                )
            ),
            
            notice && e(Notice, { 
                status: notice.type, 
                isDismissible: true, 
                onRemove: function() { setNotice(null); }
            }, notice.message),
            
            // Datenschutzerklärung (Pflicht)
            e(Card, { style: { marginBottom: '24px' } },
                e(CardHeader, {},
                    e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                        e('span', { className: 'dashicons dashicons-lock', style: { fontSize: '20px', color: '#ef4444' } }),
                        e('strong', null, 'Datenschutzerklärung'),
                        e('span', { style: { 
                            background: '#ef4444', 
                            color: 'white', 
                            padding: '2px 8px', 
                            borderRadius: '4px', 
                            fontSize: '11px', 
                            fontWeight: 600,
                            marginLeft: '8px'
                        } }, 'PFLICHT')
                    )
                ),
                e(CardBody, {},
                    e(VStack, { spacing: 4 },
                        e(RadioControl, {
                            label: 'Link-Typ',
                            selected: settings.privacy_type,
                            options: [
                                { label: 'Externe URL', value: 'external' },
                                { label: 'WordPress-Seite', value: 'page' }
                            ],
                            onChange: function(value) { updateSetting('privacy_type', value); }
                        }),
                        
                        settings.privacy_type === 'external' && e(TextControl, {
                            label: 'URL zur Datenschutzerklärung',
                            value: settings.privacy_url,
                            onChange: function(value) { updateSetting('privacy_url', value); },
                            placeholder: 'https://example.com/datenschutz',
                            type: 'url'
                        }),
                        
                        settings.privacy_type === 'page' && e(SelectControl, {
                            label: 'WordPress-Seite auswählen',
                            value: settings.privacy_page_id,
                            onChange: function(value) { updateSetting('privacy_page_id', value); },
                            options: [
                                { label: '-- Seite wählen --', value: '' }
                            ].concat(pages.map(function(page) {
                                return { label: page.title + ' (ID: ' + page.id + ')', value: page.id.toString() };
                            }))
                        }),
                        
                        e(Button, {
                            variant: 'secondary',
                            onClick: function() { handlePreview('privacy'); }
                        }, '🔍 Live-Preview')
                    )
                )
            ),
            
            // Impressum (Optional)
            e(Card, { style: { marginBottom: '24px' } },
                e(CardHeader, {},
                    e('div', { style: { display: 'flex', alignItems: 'center', justifyContent: 'space-between' } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                            e('span', { className: 'dashicons dashicons-admin-site-alt3', style: { fontSize: '20px', color: '#3b82f6' } }),
                            e('strong', null, 'Impressum'),
                            e('span', { style: { 
                                background: '#e5e7eb', 
                                color: '#6b7280', 
                                padding: '2px 8px', 
                                borderRadius: '4px', 
                                fontSize: '11px', 
                                fontWeight: 600,
                                marginLeft: '8px'
                            } }, 'OPTIONAL')
                        ),
                        e(CheckboxControl, {
                            checked: settings.imprint_enabled,
                            onChange: function(value) { updateSetting('imprint_enabled', value); },
                            label: 'Aktiviert'
                        })
                    )
                ),
                settings.imprint_enabled && e(CardBody, {},
                    e(VStack, { spacing: 4 },
                        e(RadioControl, {
                            label: 'Link-Typ',
                            selected: settings.imprint_type,
                            options: [
                                { label: 'Externe URL', value: 'external' },
                                { label: 'WordPress-Seite', value: 'page' }
                            ],
                            onChange: function(value) { updateSetting('imprint_type', value); }
                        }),
                        
                        settings.imprint_type === 'external' && e(TextControl, {
                            label: 'URL zum Impressum',
                            value: settings.imprint_url,
                            onChange: function(value) { updateSetting('imprint_url', value); },
                            placeholder: 'https://example.com/impressum',
                            type: 'url'
                        }),
                        
                        settings.imprint_type === 'page' && e(SelectControl, {
                            label: 'WordPress-Seite auswählen',
                            value: settings.imprint_page_id,
                            onChange: function(value) { updateSetting('imprint_page_id', value); },
                            options: [
                                { label: '-- Seite wählen --', value: '' }
                            ].concat(pages.map(function(page) {
                                return { label: page.title + ' (ID: ' + page.id + ')', value: page.id.toString() };
                            }))
                        }),
                        
                        e(Button, {
                            variant: 'secondary',
                            onClick: function() { handlePreview('imprint'); }
                        }, '🔍 Live-Preview')
                    )
                )
            ),
            
            // AGB (Optional)
            e(Card, { style: { marginBottom: '24px' } },
                e(CardHeader, {},
                    e('div', { style: { display: 'flex', alignItems: 'center', justifyContent: 'space-between' } },
                        e('div', { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                            e('span', { className: 'dashicons dashicons-media-text', style: { fontSize: '20px', color: '#8b5cf6' } }),
                            e('strong', null, 'Allgemeine Geschäftsbedingungen (AGB)'),
                            e('span', { style: { 
                                background: '#e5e7eb', 
                                color: '#6b7280', 
                                padding: '2px 8px', 
                                borderRadius: '4px', 
                                fontSize: '11px', 
                                fontWeight: 600,
                                marginLeft: '8px'
                            } }, 'OPTIONAL')
                        ),
                        e(CheckboxControl, {
                            checked: settings.tos_enabled,
                            onChange: function(value) { updateSetting('tos_enabled', value); },
                            label: 'Aktiviert'
                        })
                    )
                ),
                settings.tos_enabled && e(CardBody, {},
                    e(VStack, { spacing: 4 },
                        e(RadioControl, {
                            label: 'Link-Typ',
                            selected: settings.tos_type,
                            options: [
                                { label: 'Externe URL', value: 'external' },
                                { label: 'WordPress-Seite', value: 'page' }
                            ],
                            onChange: function(value) { updateSetting('tos_type', value); }
                        }),
                        
                        settings.tos_type === 'external' && e(TextControl, {
                            label: 'URL zu den AGB',
                            value: settings.tos_url,
                            onChange: function(value) { updateSetting('tos_url', value); },
                            placeholder: 'https://example.com/agb',
                            type: 'url'
                        }),
                        
                        settings.tos_type === 'page' && e(SelectControl, {
                            label: 'WordPress-Seite auswählen',
                            value: settings.tos_page_id,
                            onChange: function(value) { updateSetting('tos_page_id', value); },
                            options: [
                                { label: '-- Seite wählen --', value: '' }
                            ].concat(pages.map(function(page) {
                                return { label: page.title + ' (ID: ' + page.id + ')', value: page.id.toString() };
                            }))
                        }),
                        
                        e(Button, {
                            variant: 'secondary',
                            onClick: function() { handlePreview('tos'); }
                        }, '🔍 Live-Preview')
                    )
                )
            ),
            
            // Save Button
            e('div', { style: { marginTop: '32px', paddingTop: '24px', borderTop: '1px solid #e5e7eb' } },
                e(Button, {
                    variant: 'primary',
                    onClick: handleSave,
                    isBusy: saving,
                    disabled: saving
                }, saving ? 'Wird gespeichert...' : 'Einstellungen speichern')
            )
        );
    }
    
    // ========================================================================
    // 2. FAQ INTELLIGENCE DASHBOARD
    // ========================================================================
    
    /**
     * FAQ Intelligence Dashboard
     * 
     * Features:
     * - 3 Metric Boxes: Total FAQs, Durchschnittliche Match-Rate, Usage 30 Tage
     * - Top 10 FAQ-Tabelle mit farbcodierter Success-Rate
     * - Action Buttons: Embeddings neu trainieren, Content syncen, JSON exportieren
     * - Konfidenz-Indikatoren: Grün ≥80%, Gelb 60-79%, Rot <60%
     */
    function FAQIntelligenceTab({ config }) {
        const [stats, setStats] = useState({
            total_faqs: 0,
            avg_match_rate: 0,
            usage_30d: 0
        });
        const [topFAQs, setTopFAQs] = useState([]);
        const [loading, setLoading] = useState(true);
        const [actionInProgress, setActionInProgress] = useState(null);
        const [notice, setNotice] = useState(null);
        
        // Load FAQ statistics
        useEffect(function() {
            loadStats();
        }, []);
        
        function loadStats() {
            setLoading(true);
            wp.apiFetch({ 
                path: '/dual-chatbot/v1/faq/stats', 
                headers: { 'X-WP-Nonce': config.nonce } 
            }).then(function(data) {
                setStats(data.stats || stats);
                setTopFAQs(data.top_faqs || []);
                setLoading(false);
            }).catch(function(err) {
                console.error('Error loading FAQ stats:', err);
                setNotice({ type: 'error', message: 'Fehler beim Laden der FAQ-Statistiken' });
                setLoading(false);
            });
        }
        
        function handleRetrainEmbeddings() {
            if (!confirm('Möchten Sie alle FAQ-Embeddings neu trainieren? Dies kann mehrere Minuten dauern.')) {
                return;
            }
            
            setActionInProgress('retrain');
            setNotice(null);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/faq/retrain',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(response) {
                setActionInProgress(null);
                setNotice({ 
                    type: 'success', 
                    message: 'Embeddings erfolgreich trainiert! ' + response.processed + ' FAQs verarbeitet.' 
                });
                loadStats();
            }).catch(function(err) {
                setActionInProgress(null);
                setNotice({ type: 'error', message: 'Fehler beim Trainieren: ' + (err.message || 'Unbekannter Fehler') });
            });
        }
        
        function handleContentSync() {
            setActionInProgress('sync');
            setNotice(null);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/content/sync',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(response) {
                setActionInProgress(null);
                setNotice({ 
                    type: 'success', 
                    message: 'Content synchronisiert! ' + response.faqs_extracted + ' FAQs extrahiert aus ' + response.processed + ' Posts.' 
                });
                loadStats();
            }).catch(function(err) {
                setActionInProgress(null);
                setNotice({ type: 'error', message: 'Fehler beim Synchronisieren: ' + (err.message || 'Unbekannter Fehler') });
            });
        }
        
        function handleExportJSON() {
            setActionInProgress('export');
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/faq/export',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(response) {
                // Create download link
                const blob = new Blob([JSON.stringify(response, null, 2)], { type: 'application/json' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'faq-export-' + new Date().toISOString().split('T')[0] + '.json';
                a.click();
                URL.revokeObjectURL(url);
                
                setActionInProgress(null);
                setNotice({ type: 'success', message: 'FAQ-Export erfolgreich heruntergeladen!' });
            }).catch(function(err) {
                setActionInProgress(null);
                setNotice({ type: 'error', message: 'Fehler beim Exportieren: ' + (err.message || 'Unbekannter Fehler') });
            });
        }
        
        function getSuccessRateColor(rate) {
            if (rate >= 80) return '#10b981'; // Grün
            if (rate >= 60) return '#f59e0b'; // Gelb
            return '#ef4444'; // Rot
        }
        
        function getConfidenceBadge(confidence) {
            const colors = {
                'exact': '#10b981',
                'semantic': '#84cc16',
                'fuzzy': '#f59e0b',
                'context': '#f97316',
                'rag': '#ef4444'
            };
            const labels = {
                'exact': 'Exakt',
                'semantic': 'Semantisch',
                'fuzzy': 'Fuzzy',
                'context': 'Kontext',
                'rag': 'RAG'
            };
            return e('span', {
                style: {
                    background: colors[confidence] || '#6b7280',
                    color: 'white',
                    padding: '4px 8px',
                    borderRadius: '4px',
                    fontSize: '11px',
                    fontWeight: 600
                }
            }, labels[confidence] || confidence);
        }
        
        if (loading) {
            return e('div', { style: { padding: '40px', textAlign: 'center' } },
                e(Spinner),
                e('p', { style: { marginTop: '16px' } }, 'Lade FAQ-Statistiken...')
            );
        }
        
        return e('div', { className: 'dcb-faq-intelligence-tab' },
            e('div', { style: { marginBottom: '32px' } },
                e('h2', { style: { fontSize: '22px', marginBottom: '8px' } }, '🧠 FAQ Intelligence Dashboard'),
                e('p', { style: { color: '#6b7280', marginTop: 0 } }, 
                    'Überwachen Sie die Performance Ihres FAQ-Systems mit 5 Matching-Strategien (Exact, Semantic, Fuzzy, Context, RAG).'
                )
            ),
            
            notice && e(Notice, { 
                status: notice.type, 
                isDismissible: true, 
                onRemove: function() { setNotice(null); }
            }, notice.message),
            
            // Metric Boxes
            e('div', { 
                style: { 
                    display: 'grid', 
                    gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', 
                    gap: '20px', 
                    marginBottom: '32px' 
                } 
            },
                e(Card, {},
                    e(CardBody, { style: { textAlign: 'center' } },
                        e('div', { style: { fontSize: '48px', fontWeight: 'bold', color: '#667eea' } }, 
                            stats.total_faqs.toLocaleString()
                        ),
                        e('div', { style: { fontSize: '12px', color: '#6b7280', textTransform: 'uppercase', fontWeight: 600, marginTop: '8px' } }, 
                            'FAQs Indexiert'
                        )
                    )
                ),
                e(Card, {},
                    e(CardBody, { style: { textAlign: 'center' } },
                        e('div', { style: { fontSize: '48px', fontWeight: 'bold', color: stats.avg_match_rate >= 80 ? '#10b981' : (stats.avg_match_rate >= 60 ? '#f59e0b' : '#ef4444') } }, 
                            stats.avg_match_rate + '%'
                        ),
                        e('div', { style: { fontSize: '12px', color: '#6b7280', textTransform: 'uppercase', fontWeight: 600, marginTop: '8px' } }, 
                            'Durchschn. Match-Rate'
                        )
                    )
                ),
                e(Card, {},
                    e(CardBody, { style: { textAlign: 'center' } },
                        e('div', { style: { fontSize: '48px', fontWeight: 'bold', color: '#8b5cf6' } }, 
                            stats.usage_30d.toLocaleString()
                        ),
                        e('div', { style: { fontSize: '12px', color: '#6b7280', textTransform: 'uppercase', fontWeight: 600, marginTop: '8px' } }, 
                            'Usage (30 Tage)'
                        )
                    )
                )
            ),
            
            // Top 10 FAQs Table
            e(Card, { style: { marginBottom: '24px' } },
                e(CardHeader, {},
                    e('strong', null, '📊 Top 10 FAQs nach Nutzung')
                ),
                e(CardBody, {},
                    topFAQs.length === 0 ? e('p', { style: { textAlign: 'center', color: '#6b7280', padding: '40px' } },
                        'Noch keine FAQ-Daten vorhanden. Starten Sie den Content-Sync, um FAQs zu extrahieren.'
                    ) : e('table', { 
                        className: 'widefat striped', 
                        style: { borderCollapse: 'collapse', width: '100%' }
                    },
                        e('thead', {},
                            e('tr', {},
                                e('th', { style: { padding: '12px', textAlign: 'left' } }, 'Frage'),
                                e('th', { style: { padding: '12px', textAlign: 'center', width: '100px' } }, 'Nutzung'),
                                e('th', { style: { padding: '12px', textAlign: 'center', width: '120px' } }, 'Success Rate'),
                                e('th', { style: { padding: '12px', textAlign: 'center', width: '100px' } }, 'Beste Strategie'),
                                e('th', { style: { padding: '12px', textAlign: 'center', width: '120px' } }, 'Letzte Nutzung')
                            )
                        ),
                        e('tbody', {},
                            topFAQs.map(function(faq, idx) {
                                return e('tr', { key: faq.id },
                                    e('td', { style: { padding: '12px' } },
                                        e('div', { style: { fontWeight: 500, marginBottom: '4px' } }, faq.question),
                                        e('div', { style: { fontSize: '12px', color: '#6b7280', maxWidth: '400px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' } }, 
                                            faq.answer
                                        )
                                    ),
                                    e('td', { style: { padding: '12px', textAlign: 'center', fontWeight: 'bold', fontSize: '16px' } }, 
                                        faq.usage_count
                                    ),
                                    e('td', { style: { padding: '12px', textAlign: 'center' } },
                                        e('div', { style: { fontSize: '20px', fontWeight: 'bold', color: getSuccessRateColor(faq.success_rate) } },
                                            faq.success_rate + '%'
                                        ),
                                        e('div', { style: { fontSize: '11px', color: '#6b7280', marginTop: '2px' } },
                                            faq.positive_feedback + ' 👍 / ' + faq.negative_feedback + ' 👎'
                                        )
                                    ),
                                    e('td', { style: { padding: '12px', textAlign: 'center' } },
                                        getConfidenceBadge(faq.best_strategy)
                                    ),
                                    e('td', { style: { padding: '12px', textAlign: 'center', fontSize: '12px', color: '#6b7280' } },
                                        new Date(faq.last_used).toLocaleDateString('de-DE')
                                    )
                                );
                            })
                        )
                    )
                )
            ),
            
            // Action Buttons
            e(Card, {},
                e(CardHeader, {},
                    e('strong', null, '⚡ Aktionen')
                ),
                e(CardBody, {},
                    e('div', { style: { display: 'flex', gap: '12px', flexWrap: 'wrap' } },
                        e(Button, {
                            variant: 'primary',
                            onClick: handleRetrainEmbeddings,
                            isBusy: actionInProgress === 'retrain',
                            disabled: actionInProgress !== null
                        }, '🔄 Embeddings neu trainieren'),
                        
                        e(Button, {
                            variant: 'secondary',
                            onClick: handleContentSync,
                            isBusy: actionInProgress === 'sync',
                            disabled: actionInProgress !== null
                        }, '📥 WordPress-Content synchronisieren'),
                        
                        e(Button, {
                            variant: 'secondary',
                            onClick: handleExportJSON,
                            isBusy: actionInProgress === 'export',
                            disabled: actionInProgress !== null
                        }, '💾 FAQs als JSON exportieren')
                    ),
                    e('p', { style: { marginTop: '16px', fontSize: '13px', color: '#6b7280' } },
                        '💡 ',
                        e('strong', null, 'Tipp:'),
                        ' Embeddings sollten nach größeren Content-Änderungen neu trainiert werden, um die Matching-Qualität zu maximieren.'
                    )
                )
            )
        );
    }
    
    // ========================================================================
    // 3. COMPLIANCE DASHBOARD
    // ========================================================================
    
    /**
     * Compliance Dashboard
     * 
     * Features:
     * - 5 Metric Boxes: Total Records, Active Policies, Legal Holds, Scheduled Deletions, Executed Monthly
     * - Compliance Report Generator mit DateRangePicker
     * - Retention-Kategorien-Tabelle (6 Kategorien: accounting 7y, legal 3y, operational_member 210d, operational_guest 30d, operational_general 90d, temporary 7d)
     * - Legal Hold Modal (Apply/Release mit Reason)
     * - Audit Log Display (letzte 100 Einträge)
     */
    function ComplianceTab({ config }) {
        const [metrics, setMetrics] = useState({
            total_records: 0,
            active_policies: 0,
            legal_holds: 0,
            scheduled_deletions: 0,
            executed_monthly: 0
        });
        const [retentionCategories, setRetentionCategories] = useState([]);
        const [auditLog, setAuditLog] = useState([]);
        const [loading, setLoading] = useState(true);
        const [notice, setNotice] = useState(null);
        const [reportDateRange, setReportDateRange] = useState({
            start: new Date(Date.now() - 30 * 24 * 60 * 60 * 1000).toISOString().split('T')[0],
            end: new Date().toISOString().split('T')[0]
        });
        const [generatingReport, setGeneratingReport] = useState(false);
        const [legalHoldModal, setLegalHoldModal] = useState(null);
        
        // Load compliance data
        useEffect(function() {
            loadComplianceData();
        }, []);
        
        function loadComplianceData() {
            setLoading(true);
            wp.apiFetch({ 
                path: '/dual-chatbot/v1/compliance/overview', 
                headers: { 'X-WP-Nonce': config.nonce } 
            }).then(function(data) {
                setMetrics(data.metrics || metrics);
                setRetentionCategories(data.retention_categories || []);
                setAuditLog(data.audit_log || []);
                setLoading(false);
            }).catch(function(err) {
                console.error('Error loading compliance data:', err);
                setNotice({ type: 'error', message: 'Fehler beim Laden der Compliance-Daten' });
                setLoading(false);
            });
        }
        
        function handleGenerateReport() {
            setGeneratingReport(true);
            setNotice(null);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/retention/report?start_date=' + reportDateRange.start + '&end_date=' + reportDateRange.end,
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(report) {
                // Show report in modal or download
                alert('Compliance-Score: ' + report.compliance_score + '%\n\n' + 
                      'Datensätze gesamt: ' + report.summary.total_records + '\n' +
                      'Aktive Policies: ' + report.summary.active_records + '\n' +
                      'Legal Holds: ' + report.summary.legal_holds + '\n\n' +
                      (report.issues.length > 0 ? 'Probleme erkannt:\n' + report.issues.join('\n') : 'Keine Probleme erkannt ✅'));
                setGeneratingReport(false);
            }).catch(function(err) {
                setGeneratingReport(false);
                setNotice({ type: 'error', message: 'Fehler beim Erstellen des Reports: ' + (err.message || 'Unbekannter Fehler') });
            });
        }
        
        function handleApplyLegalHold(resourceType, resourceId, reason) {
            wp.apiFetch({
                path: '/dual-chatbot/v1/retention/legal-hold',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce },
                data: { resource_type: resourceType, resource_id: resourceId, reason: reason }
            }).then(function() {
                setNotice({ type: 'success', message: 'Legal Hold erfolgreich angewendet!' });
                setLegalHoldModal(null);
                loadComplianceData();
            }).catch(function(err) {
                setNotice({ type: 'error', message: 'Fehler beim Anwenden: ' + (err.message || 'Unbekannter Fehler') });
            });
        }
        
        function handleReleaseLegalHold(policyId) {
            if (!confirm('Möchten Sie den Legal Hold wirklich aufheben?')) {
                return;
            }
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/retention/legal-hold/' + policyId,
                method: 'DELETE',
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function() {
                setNotice({ type: 'success', message: 'Legal Hold erfolgreich aufgehoben!' });
                loadComplianceData();
            }).catch(function(err) {
                setNotice({ type: 'error', message: 'Fehler beim Aufheben: ' + (err.message || 'Unbekannter Fehler') });
            });
        }
        
        if (loading) {
            return e('div', { style: { padding: '40px', textAlign: 'center' } },
                e(Spinner),
                e('p', { style: { marginTop: '16px' } }, 'Lade Compliance-Daten...')
            );
        }
        
        return e('div', { className: 'dcb-compliance-tab' },
            e('div', { style: { marginBottom: '32px' } },
                e('h2', { style: { fontSize: '22px', marginBottom: '8px' } }, '🔒 Compliance Dashboard'),
                e('p', { style: { color: '#6b7280', marginTop: 0 } }, 
                    'Überwachen Sie die Einhaltung der Datenschutzvorschriften (DSGVO, §132 BAO, §1486 ABGB). Retention-Engine verwaltet 6 Kategorien.'
                )
            ),
            
            notice && e(Notice, { 
                status: notice.type, 
                isDismissible: true, 
                onRemove: function() { setNotice(null); }
            }, notice.message),
            
            // Metric Boxes
            e('div', { 
                style: { 
                    display: 'grid', 
                    gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', 
                    gap: '16px', 
                    marginBottom: '32px' 
                } 
            },
                e(Card, {},
                    e(CardBody, { style: { textAlign: 'center', padding: '20px' } },
                        e('div', { style: { fontSize: '36px', fontWeight: 'bold', color: '#667eea' } }, 
                            metrics.total_records.toLocaleString()
                        ),
                        e('div', { style: { fontSize: '11px', color: '#6b7280', textTransform: 'uppercase', fontWeight: 600, marginTop: '8px' } }, 
                            'Datensätze gesamt'
                        )
                    )
                ),
                e(Card, {},
                    e(CardBody, { style: { textAlign: 'center', padding: '20px' } },
                        e('div', { style: { fontSize: '36px', fontWeight: 'bold', color: '#10b981' } }, 
                            metrics.active_policies.toLocaleString()
                        ),
                        e('div', { style: { fontSize: '11px', color: '#6b7280', textTransform: 'uppercase', fontWeight: 600, marginTop: '8px' } }, 
                            'Aktive Policies'
                        )
                    )
                ),
                e(Card, {},
                    e(CardBody, { style: { textAlign: 'center', padding: '20px' } },
                        e('div', { style: { fontSize: '36px', fontWeight: 'bold', color: '#f59e0b' } }, 
                            metrics.legal_holds.toLocaleString()
                        ),
                        e('div', { style: { fontSize: '11px', color: '#6b7280', textTransform: 'uppercase', fontWeight: 600, marginTop: '8px' } }, 
                            'Legal Holds'
                        )
                    )
                ),
                e(Card, {},
                    e(CardBody, { style: { textAlign: 'center', padding: '20px' } },
                        e('div', { style: { fontSize: '36px', fontWeight: 'bold', color: '#ef4444' } }, 
                            metrics.scheduled_deletions.toLocaleString()
                        ),
                        e('div', { style: { fontSize: '11px', color: '#6b7280', textTransform: 'uppercase', fontWeight: 600, marginTop: '8px' } }, 
                            'Löschungen (7d)'
                        )
                    )
                ),
                e(Card, {},
                    e(CardBody, { style: { textAlign: 'center', padding: '20px' } },
                        e('div', { style: { fontSize: '36px', fontWeight: 'bold', color: '#8b5cf6' } }, 
                            metrics.executed_monthly.toLocaleString()
                        ),
                        e('div', { style: { fontSize: '11px', color: '#6b7280', textTransform: 'uppercase', fontWeight: 600, marginTop: '8px' } }, 
                            'Gelöscht (30d)'
                        )
                    )
                )
            ),
            
            // Report Generator
            e(Card, { style: { marginBottom: '24px' } },
                e(CardHeader, {},
                    e('strong', null, '📊 Compliance-Report Generator')
                ),
                e(CardBody, {},
                    e(VStack, { spacing: 4 },
                        e('div', { style: { display: 'flex', gap: '16px', alignItems: 'flex-end', flexWrap: 'wrap' } },
                            e('div', { style: { flex: '1', minWidth: '200px' } },
                                e(TextControl, {
                                    label: 'Start-Datum',
                                    type: 'date',
                                    value: reportDateRange.start,
                                    onChange: function(value) { 
                                        setReportDateRange(function(prev) { 
                                            return Object.assign({}, prev, { start: value }); 
                                        }); 
                                    }
                                })
                            ),
                            e('div', { style: { flex: '1', minWidth: '200px' } },
                                e(TextControl, {
                                    label: 'End-Datum',
                                    type: 'date',
                                    value: reportDateRange.end,
                                    onChange: function(value) { 
                                        setReportDateRange(function(prev) { 
                                            return Object.assign({}, prev, { end: value }); 
                                        }); 
                                    }
                                })
                            ),
                            e(Button, {
                                variant: 'primary',
                                onClick: handleGenerateReport,
                                isBusy: generatingReport,
                                disabled: generatingReport
                            }, '📄 Report erstellen')
                        ),
                        e('p', { style: { fontSize: '13px', color: '#6b7280', margin: 0 } },
                            'Erstellt einen detaillierten Compliance-Bericht mit Score (0-100%), Kategorien-Breakdown, Legal Holds und erkannten Problemen.'
                        )
                    )
                )
            ),
            
            // Retention Categories Table
            e(Card, { style: { marginBottom: '24px' } },
                e(CardHeader, {},
                    e('strong', null, '⏱️ Aufbewahrungsfristen nach Kategorie')
                ),
                e(CardBody, {},
                    e('table', { 
                        className: 'widefat striped', 
                        style: { borderCollapse: 'collapse', width: '100%' }
                    },
                        e('thead', {},
                            e('tr', {},
                                e('th', { style: { padding: '12px', textAlign: 'left' } }, 'Kategorie'),
                                e('th', { style: { padding: '12px', textAlign: 'center' } }, 'Aufbewahrungsfrist'),
                                e('th', { style: { padding: '12px', textAlign: 'center' } }, 'Gesamt'),
                                e('th', { style: { padding: '12px', textAlign: 'center' } }, 'Aktiv'),
                                e('th', { style: { padding: '12px', textAlign: 'center' } }, 'Abgelaufen')
                            )
                        ),
                        e('tbody', {},
                            retentionCategories.map(function(cat) {
                                return e('tr', { key: cat.category },
                                    e('td', { style: { padding: '12px' } },
                                        e('strong', null, cat.category)
                                    ),
                                    e('td', { style: { padding: '12px', textAlign: 'center' } },
                                        cat.retention_days + ' Tage (' + Math.round(cat.retention_days / 365 * 10) / 10 + ' Jahre)'
                                    ),
                                    e('td', { style: { padding: '12px', textAlign: 'center', fontWeight: 'bold' } },
                                        cat.total
                                    ),
                                    e('td', { style: { padding: '12px', textAlign: 'center', color: '#10b981', fontWeight: 'bold' } },
                                        cat.active
                                    ),
                                    e('td', { style: { padding: '12px', textAlign: 'center', color: '#ef4444', fontWeight: 'bold' } },
                                        cat.expired
                                    )
                                );
                            })
                        )
                    ),
                    e('p', { style: { marginTop: '16px', fontSize: '13px', color: '#6b7280' } },
                        '📚 ',
                        e('strong', null, 'Rechtsgrundlagen:'),
                        ' §132 BAO (7 Jahre Buchhaltung), §1486 ABGB (3 Jahre Verjährung), DSGVO Art. 15/17'
                    )
                )
            ),
            
            // Audit Log
            e(Card, {},
                e(CardHeader, {},
                    e('strong', null, '📝 Audit-Log (Letzte 100 Einträge)')
                ),
                e(CardBody, {},
                    auditLog.length === 0 ? e('p', { style: { textAlign: 'center', color: '#6b7280', padding: '40px' } },
                        'Noch keine Audit-Einträge vorhanden.'
                    ) : e('table', { 
                        className: 'widefat striped', 
                        style: { borderCollapse: 'collapse', width: '100%' }
                    },
                        e('thead', {},
                            e('tr', {},
                                e('th', { style: { padding: '8px', fontSize: '12px' } }, 'Zeitstempel'),
                                e('th', { style: { padding: '8px', fontSize: '12px' } }, 'Aktion'),
                                e('th', { style: { padding: '8px', fontSize: '12px' } }, 'Ressource'),
                                e('th', { style: { padding: '8px', fontSize: '12px' } }, 'Benutzer'),
                                e('th', { style: { padding: '8px', fontSize: '12px' } }, 'IP-Adresse')
                            )
                        ),
                        e('tbody', {},
                            auditLog.slice(0, 100).map(function(entry) {
                                return e('tr', { key: entry.id },
                                    e('td', { style: { padding: '8px', fontSize: '12px' } },
                                        new Date(entry.created_at).toLocaleString('de-DE')
                                    ),
                                    e('td', { style: { padding: '8px', fontSize: '12px' } },
                                        e('code', null, entry.action_type)
                                    ),
                                    e('td', { style: { padding: '8px', fontSize: '12px' } },
                                        entry.resource_type + (entry.resource_id ? ' #' + entry.resource_id : '')
                                    ),
                                    e('td', { style: { padding: '8px', fontSize: '12px' } },
                                        entry.performed_by === 0 ? 'System' : 'User #' + entry.performed_by
                                    ),
                                    e('td', { style: { padding: '8px', fontSize: '12px', fontFamily: 'monospace' } },
                                        entry.ip_address
                                    )
                                );
                            })
                        )
                    )
                )
            )
        );
    }
    
    // ========================================================================
    // 4. PRIVACY TAB EXTENSIONS
    // ========================================================================
    
    /**
     * Privacy Tab Extension Component
     * 
     * Erweitert den existierenden Privacy-Tab mit:
     * - DSGVO Art. 15 Benutzersuche (E-Mail/ID)
     * - User Data Export Button (JSON download)
     * - User Data Delete Button (mit Bestätigung)
     * - Auto-Deletion Status Widget
     * - Privacy Notice Check
     */
    function PrivacyTabExtension({ config }) {
        const [userEmail, setUserEmail] = useState('');
        const [userData, setUserData] = useState(null);
        const [searchingUser, setSearchingUser] = useState(false);
        const [exportingData, setExportingData] = useState(false);
        const [deletingData, setDeletingData] = useState(false);
        const [notice, setNotice] = useState(null);
        const [autoDeletionStatus, setAutoDeletionStatus] = useState(null);
        
        // Load auto-deletion status
        useEffect(function() {
            wp.apiFetch({ 
                path: '/dual-chatbot/v1/settings/auto-deletion-status', 
                headers: { 'X-WP-Nonce': config.nonce } 
            }).then(function(data) {
                setAutoDeletionStatus(data);
            }).catch(function(err) {
                console.error('Error loading auto-deletion status:', err);
            });
        }, []);
        
        function handleUserSearch() {
            if (!userEmail) {
                setNotice({ type: 'error', message: 'Bitte E-Mail-Adresse oder User-ID eingeben' });
                return;
            }
            
            setSearchingUser(true);
            setNotice(null);
            setUserData(null);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/user-data?email=' + encodeURIComponent(userEmail),
                headers: { 'X-WP-Nonce': config.nonce }
            }).then(function(data) {
                setSearchingUser(false);
                setUserData(data);
                if (data.total_records === 0) {
                    setNotice({ type: 'info', message: 'Keine Daten für diesen Benutzer gefunden' });
                }
            }).catch(function(err) {
                setSearchingUser(false);
                setNotice({ type: 'error', message: 'Fehler bei der Suche: ' + (err.message || 'Unbekannter Fehler') });
            });
        }
        
        function handleExportUserData() {
            setExportingData(true);
            setNotice(null);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/user-data/export',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce },
                data: { email: userEmail }
            }).then(function(data) {
                // Download JSON
                const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'user-data-export-' + userEmail.replace('@', '-at-') + '-' + new Date().toISOString().split('T')[0] + '.json';
                a.click();
                URL.revokeObjectURL(url);
                
                setExportingData(false);
                setNotice({ type: 'success', message: 'User-Daten erfolgreich exportiert! (DSGVO Art. 15)' });
            }).catch(function(err) {
                setExportingData(false);
                setNotice({ type: 'error', message: 'Fehler beim Exportieren: ' + (err.message || 'Unbekannter Fehler') });
            });
        }
        
        function handleDeleteUserData() {
            if (!confirm('⚠️ WARNUNG: Möchten Sie wirklich ALLE Chatbot-Daten dieses Benutzers UNWIDERRUFLICH löschen?\n\nDies umfasst:\n- Chat-Logs\n- Analytics-Events\n- Sessions\n- Retention-Policies\n\nDieser Vorgang kann nicht rückgängig gemacht werden!')) {
                return;
            }
            
            setDeletingData(true);
            setNotice(null);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/user-data',
                method: 'DELETE',
                headers: { 'X-WP-Nonce': config.nonce },
                data: { email: userEmail }
            }).then(function(data) {
                setDeletingData(false);
                setUserData(null);
                setNotice({ 
                    type: 'success', 
                    message: 'User-Daten erfolgreich gelöscht! (DSGVO Art. 17) - ' + data.deleted + ' Datensätze entfernt.' 
                });
            }).catch(function(err) {
                setDeletingData(false);
                setNotice({ type: 'error', message: 'Fehler beim Löschen: ' + (err.message || 'Unbekannter Fehler') });
            });
        }
        
        return e('div', { className: 'dcb-privacy-extension', style: { marginTop: '32px' } },
            e('hr', { style: { margin: '32px 0', borderTop: '2px solid #e5e7eb' } }),
            
            e('div', { style: { marginBottom: '32px' } },
                e('h3', { style: { fontSize: '18px', marginBottom: '8px' } }, '🔍 DSGVO-Benutzersuche'),
                e('p', { style: { color: '#6b7280', marginTop: 0 } }, 
                    'Suchen Sie nach Benutzerdaten (Art. 15 DSGVO Auskunftsrecht) und exportieren oder löschen Sie diese (Art. 17 Recht auf Vergessenwerden).'
                )
            ),
            
            notice && e(Notice, { 
                status: notice.type, 
                isDismissible: true, 
                onRemove: function() { setNotice(null); }
            }, notice.message),
            
            // User Search Card
            e(Card, { style: { marginBottom: '24px' } },
                e(CardBody, {},
                    e(VStack, { spacing: 4 },
                        e('div', { style: { display: 'flex', gap: '12px', alignItems: 'flex-end' } },
                            e('div', { style: { flex: '1' } },
                                e(TextControl, {
                                    label: 'E-Mail-Adresse oder User-ID',
                                    value: userEmail,
                                    onChange: setUserEmail,
                                    placeholder: 'user@example.com oder 123',
                                    type: 'text'
                                })
                            ),
                            e(Button, {
                                variant: 'primary',
                                onClick: handleUserSearch,
                                isBusy: searchingUser,
                                disabled: searchingUser || !userEmail
                            }, '🔍 Benutzer suchen')
                        )
                    )
                )
            ),
            
            // User Data Results
            userData && userData.total_records > 0 && e(Card, { style: { marginBottom: '24px' } },
                e(CardHeader, {},
                    e('strong', null, '👤 Gefundene Daten für: ' + userEmail)
                ),
                e(CardBody, {},
                    e(VStack, { spacing: 3 },
                        e('div', { style: { display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: '12px' } },
                            e('div', { style: { background: '#f3f4f6', padding: '12px', borderRadius: '6px' } },
                                e('div', { style: { fontSize: '24px', fontWeight: 'bold', color: '#667eea' } }, userData.chat_logs || 0),
                                e('div', { style: { fontSize: '11px', color: '#6b7280', marginTop: '4px' } }, 'Chat-Logs')
                            ),
                            e('div', { style: { background: '#f3f4f6', padding: '12px', borderRadius: '6px' } },
                                e('div', { style: { fontSize: '24px', fontWeight: 'bold', color: '#10b981' } }, userData.analytics || 0),
                                e('div', { style: { fontSize: '11px', color: '#6b7280', marginTop: '4px' } }, 'Analytics-Events')
                            ),
                            e('div', { style: { background: '#f3f4f6', padding: '12px', borderRadius: '6px' } },
                                e('div', { style: { fontSize: '24px', fontWeight: 'bold', color: '#f59e0b' } }, userData.sessions || 0),
                                e('div', { style: { fontSize: '11px', color: '#6b7280', marginTop: '4px' } }, 'Sessions')
                            ),
                            e('div', { style: { background: '#f3f4f6', padding: '12px', borderRadius: '6px' } },
                                e('div', { style: { fontSize: '24px', fontWeight: 'bold', color: '#8b5cf6' } }, userData.retention_policies || 0),
                                e('div', { style: { fontSize: '11px', color: '#6b7280', marginTop: '4px' } }, 'Retention-Policies')
                            )
                        ),
                        
                        e('div', { style: { display: 'flex', gap: '12px', paddingTop: '12px', borderTop: '1px solid #e5e7eb' } },
                            e(Button, {
                                variant: 'secondary',
                                onClick: handleExportUserData,
                                isBusy: exportingData,
                                disabled: exportingData || deletingData
                            }, '💾 Daten exportieren (Art. 15)'),
                            
                            e(Button, {
                                variant: 'secondary',
                                onClick: handleDeleteUserData,
                                isBusy: deletingData,
                                disabled: exportingData || deletingData,
                                isDestructive: true
                            }, '🗑️ Daten löschen (Art. 17)')
                        )
                    )
                )
            ),
            
            // Auto-Deletion Status Widget
            autoDeletionStatus && e(Card, {},
                e(CardHeader, {},
                    e('strong', null, '⚙️ Automatische Datenlöschung')
                ),
                e(CardBody, {},
                    e('div', { style: { display: 'flex', alignItems: 'center', justifyContent: 'space-between' } },
                        e('div', {},
                            e('div', { style: { fontWeight: 500, marginBottom: '4px' } }, 
                                autoDeletionStatus.enabled ? '✅ Aktiviert' : '❌ Deaktiviert'
                            ),
                            e('div', { style: { fontSize: '13px', color: '#6b7280' } },
                                autoDeletionStatus.enabled 
                                    ? 'Läuft täglich um 02:00 Uhr (Nächster Lauf: ' + autoDeletionStatus.next_run + ')'
                                    : 'Aktivieren Sie den Cron-Job für automatische Löschungen'
                            )
                        ),
                        autoDeletionStatus.enabled && e('div', { style: { textAlign: 'right' } },
                            e('div', { style: { fontSize: '20px', fontWeight: 'bold', color: '#667eea' } }, 
                                autoDeletionStatus.stats.scheduled || 0
                            ),
                            e('div', { style: { fontSize: '11px', color: '#6b7280' } }, 'Geplante Löschungen')
                        )
                    )
                )
            )
        );
    }
    
    // ========================================================================
    // 5. KNOWLEDGE BASE TAB EXTENSIONS
    // ========================================================================
    
    /**
     * Knowledge Base Tab Extension Component
     * 
     * Erweitert den existierenden Knowledge Base Tab mit:
     * - FAQ Extraction Toggle (Auto-Sync aktivieren/deaktivieren)
     * - Preview extrahierter FAQs mit Confidence-Scores
     * - Kategorie-Zuweisung Dropdown
     * - Bulk Actions (Approve All, Delete All)
     */
    function KnowledgeBaseTabExtension({ config }) {
        const [autoSyncEnabled, setAutoSyncEnabled] = useState(false);
        const [extractedFAQs, setExtractedFAQs] = useState([]);
        const [loading, setLoading] = useState(true);
        const [notice, setNotice] = useState(null);
        const [processingBulk, setProcessingBulk] = useState(false);
        
        // Load settings and extracted FAQs
        useEffect(function() {
            Promise.all([
                wp.apiFetch({ 
                    path: '/dual-chatbot/v1/settings/auto-sync', 
                    headers: { 'X-WP-Nonce': config.nonce } 
                }),
                wp.apiFetch({ 
                    path: '/dual-chatbot/v1/faq/extracted', 
                    headers: { 'X-WP-Nonce': config.nonce } 
                })
            ]).then(function(results) {
                setAutoSyncEnabled(results[0].enabled || false);
                setExtractedFAQs(results[1].faqs || []);
                setLoading(false);
            }).catch(function(err) {
                console.error('Error loading KB extension data:', err);
                setLoading(false);
            });
        }, []);
        
        function handleToggleAutoSync(value) {
            setAutoSyncEnabled(value);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/settings/auto-sync',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce },
                data: { enabled: value }
            }).then(function() {
                setNotice({ 
                    type: 'success', 
                    message: value ? 'Auto-Sync aktiviert! FAQs werden automatisch beim Speichern von Posts extrahiert.' : 'Auto-Sync deaktiviert.' 
                });
            }).catch(function(err) {
                setNotice({ type: 'error', message: 'Fehler beim Speichern: ' + (err.message || 'Unbekannter Fehler') });
                setAutoSyncEnabled(!value); // Revert on error
            });
        }
        
        function handleBulkApprove() {
            if (!confirm('Möchten Sie alle ' + extractedFAQs.length + ' extrahierten FAQs genehmigen und in den Index übernehmen?')) {
                return;
            }
            
            setProcessingBulk(true);
            setNotice(null);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/faq/bulk-approve',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce },
                data: { faq_ids: extractedFAQs.map(function(f) { return f.id; }) }
            }).then(function(response) {
                setProcessingBulk(false);
                setExtractedFAQs([]);
                setNotice({ type: 'success', message: response.approved + ' FAQs erfolgreich genehmigt!' });
            }).catch(function(err) {
                setProcessingBulk(false);
                setNotice({ type: 'error', message: 'Fehler beim Genehmigen: ' + (err.message || 'Unbekannter Fehler') });
            });
        }
        
        function handleBulkDelete() {
            if (!confirm('⚠️ Möchten Sie alle ' + extractedFAQs.length + ' extrahierten FAQs LÖSCHEN?')) {
                return;
            }
            
            setProcessingBulk(true);
            setNotice(null);
            
            wp.apiFetch({
                path: '/dual-chatbot/v1/faq/bulk-delete',
                method: 'POST',
                headers: { 'X-WP-Nonce': config.nonce },
                data: { faq_ids: extractedFAQs.map(function(f) { return f.id; }) }
            }).then(function(response) {
                setProcessingBulk(false);
                setExtractedFAQs([]);
                setNotice({ type: 'success', message: response.deleted + ' FAQs erfolgreich gelöscht!' });
            }).catch(function(err) {
                setProcessingBulk(false);
                setNotice({ type: 'error', message: 'Fehler beim Löschen: ' + (err.message || 'Unbekannter Fehler') });
            });
        }
        
        function getConfidenceBadge(confidence) {
            const color = confidence >= 90 ? '#10b981' : confidence >= 80 ? '#84cc16' : '#f59e0b';
            return e('span', {
                style: {
                    background: color,
                    color: 'white',
                    padding: '4px 8px',
                    borderRadius: '4px',
                    fontSize: '11px',
                    fontWeight: 600
                }
            }, confidence + '%');
        }
        
        if (loading) {
            return e('div', { style: { padding: '40px', textAlign: 'center' } },
                e(Spinner),
                e('p', { style: { marginTop: '16px' } }, 'Lade Wissensbasis-Daten...')
            );
        }
        
        return e('div', { className: 'dcb-kb-extension', style: { marginTop: '32px' } },
            e('hr', { style: { margin: '32px 0', borderTop: '2px solid #e5e7eb' } }),
            
            e('div', { style: { marginBottom: '32px' } },
                e('h3', { style: { fontSize: '18px', marginBottom: '8px' } }, '🤖 Automatische FAQ-Extraktion'),
                e('p', { style: { color: '#6b7280', marginTop: 0 } }, 
                    'Extrahieren Sie automatisch FAQs aus WordPress-Posts und -Pages mit 2 Pattern-Recognition-Strategien (Explicit 95%, Implicit 80% Confidence).'
                )
            ),
            
            notice && e(Notice, { 
                status: notice.type, 
                isDismissible: true, 
                onRemove: function() { setNotice(null); }
            }, notice.message),
            
            // Auto-Sync Toggle
            e(Card, { style: { marginBottom: '24px' } },
                e(CardBody, {},
                    e(CheckboxControl, {
                        label: '🔄 Automatische FAQ-Extraktion aktivieren',
                        help: 'Wenn aktiviert, werden FAQs automatisch beim Speichern von Posts/Pages extrahiert und hier zur Genehmigung angezeigt.',
                        checked: autoSyncEnabled,
                        onChange: handleToggleAutoSync
                    })
                )
            ),
            
            // Extracted FAQs Preview
            extractedFAQs.length > 0 && e(Card, { style: { marginBottom: '24px' } },
                e(CardHeader, {},
                    e('div', { style: { display: 'flex', alignItems: 'center', justifyContent: 'space-between' } },
                        e('strong', null, '📋 Extrahierte FAQs (' + extractedFAQs.length + ')'),
                        e('div', { style: { display: 'flex', gap: '8px' } },
                            e(Button, {
                                variant: 'secondary',
                                size: 'small',
                                onClick: handleBulkApprove,
                                isBusy: processingBulk,
                                disabled: processingBulk
                            }, '✅ Alle genehmigen'),
                            e(Button, {
                                variant: 'secondary',
                                size: 'small',
                                onClick: handleBulkDelete,
                                isBusy: processingBulk,
                                disabled: processingBulk,
                                isDestructive: true
                            }, '🗑️ Alle löschen')
                        )
                    )
                ),
                e(CardBody, {},
                    e('table', { 
                        className: 'widefat striped', 
                        style: { borderCollapse: 'collapse', width: '100%' }
                    },
                        e('thead', {},
                            e('tr', {},
                                e('th', { style: { padding: '12px', textAlign: 'left' } }, 'Frage'),
                                e('th', { style: { padding: '12px', textAlign: 'center', width: '100px' } }, 'Confidence'),
                                e('th', { style: { padding: '12px', textAlign: 'left', width: '150px' } }, 'Quelle')
                            )
                        ),
                        e('tbody', {},
                            extractedFAQs.map(function(faq) {
                                return e('tr', { key: faq.id },
                                    e('td', { style: { padding: '12px' } },
                                        e('div', { style: { fontWeight: 500, marginBottom: '4px' } }, faq.question),
                                        e('div', { style: { fontSize: '12px', color: '#6b7280', maxWidth: '400px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' } }, 
                                            faq.answer
                                        )
                                    ),
                                    e('td', { style: { padding: '12px', textAlign: 'center' } },
                                        getConfidenceBadge(faq.confidence)
                                    ),
                                    e('td', { style: { padding: '12px', fontSize: '12px', color: '#6b7280' } },
                                        e('a', { href: faq.source_url, target: '_blank', rel: 'noopener noreferrer' },
                                            faq.source_title || 'Post #' + faq.source_id
                                        )
                                    )
                                );
                            })
                        )
                    )
                )
            ),
            
            extractedFAQs.length === 0 && e(Card, {},
                e(CardBody, {},
                    e('p', { style: { textAlign: 'center', color: '#6b7280', padding: '40px', margin: 0 } },
                        autoSyncEnabled 
                            ? '✅ Auto-Sync aktiviert! Speichern Sie Posts/Pages mit "Frage: ... Antwort: ..." Pattern, um FAQs zu extrahieren.'
                            : 'ℹ️ Aktivieren Sie Auto-Sync, um FAQs automatisch aus WordPress-Content zu extrahieren.'
                    )
                )
            )
        );
    }
    
    // Export für Integration in admin.js
    window.DualChatbotComponents = window.DualChatbotComponents || {};
    window.DualChatbotComponents.LegalLinksTab = LegalLinksTab;
    window.DualChatbotComponents.FAQIntelligenceTab = FAQIntelligenceTab;
    window.DualChatbotComponents.ComplianceTab = ComplianceTab;
    window.DualChatbotComponents.PrivacyTabExtension = PrivacyTabExtension;
    window.DualChatbotComponents.KnowledgeBaseTabExtension = KnowledgeBaseTabExtension;
    
})();
