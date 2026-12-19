/**
 * Visual Gutenberg Blocks for Neurg / Verband.
 *
 * Gives non-technical volunteers point-and-click blocks with live previews
 * for maps, events, teams, sub-chapters, contact forms, newsletters, and donations.
 *
 * @package Neurg_Kreisverband
 */

( function () {
    var el                = wp.element.createElement;
    var registerBlock     = wp.blocks.registerBlockType;
    var InspectorControls = wp.blockEditor.InspectorControls;
    var useBlockProps     = wp.blockEditor.useBlockProps;
    var PanelBody         = wp.components.PanelBody;
    var SelectControl     = wp.components.SelectControl;
    var RangeControl      = wp.components.RangeControl;
    var TextControl       = wp.components.TextControl;
    var ToggleControl     = wp.components.ToggleControl;
    var ServerSideRender  = wp.serverSideRender;

    var data            = window.gkBlocksData || {};
    var abteilungen     = data.abteilungen || [ { value: '', label: '— Alle Personen —' } ];
    var chaptersById    = data.chaptersById || [ { value: 0, label: '— Automatisch —' } ];
    var chaptersBySlug  = data.chaptersBySlug || [ { value: '', label: '— Automatisch —' } ];
    var eventCategories = data.eventCategories || [ { value: '', label: '— Alle Kategorien —' } ];

    function previewBox( blockName, title, attributes, inspector ) {
        var blockProps = useBlockProps( { className: 'gk-editor-block-shell' } );
        return el(
            'div',
            blockProps,
            inspector,
            el(
                'div',
                {
                    className: 'gk-block-abteilung-bar',
                    style: {
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'space-between',
                        padding: '8px 12px',
                        background: '#e6f4ea',
                        color: '#005538',
                        borderRadius: '4px 4px 0 0',
                        fontSize: '13px',
                        fontWeight: 600,
                    },
                },
                el( 'span', {}, title ),
                el( 'span', { style: { fontWeight: 400, fontSize: '12px' } }, 'Verband-Block' )
            ),
            el(
                'div',
                {
                    style: {
                        border: '1px solid #dcdcde',
                        borderTop: 'none',
                        padding: '12px',
                        background: '#fff',
                        pointerEvents: 'none',
                    },
                },
                el(
                    ServerSideRender,
                    {
						block: blockName,
						attributes: attributes,
                    }
                )
            )
        );
    }

    // 1. Interaktive Verbandskarte
    registerBlock(
        'gk/map',
        {
			title: 'Verbandskarte',
			description: 'Zeigt die interaktive Karte mit Suchfeld für eine Gliederung und ihre Untergebiete.',
			icon: 'location-alt',
			category: 'neurg',
			keywords: [ 'karte', 'kreiskarte', 'landkarte', 'gliederungen', 'map' ],
			supports: { html: false, align: [ 'wide', 'full' ] },
			edit: function ( props ) {
				var attrs     = props.attributes;
				var set       = props.setAttributes;
				var inspector = el(
                    InspectorControls,
                    {},
                    el(
                        PanelBody,
                        { title: 'Karten-Einstellungen', initialOpen: true },
                        el(
                            SelectControl,
                            {
								label: 'Gliederung',
								help: 'Wähle die Ebene, deren Karte angezeigt werden soll.',
								value: String( attrs.termId || 0 ),
								options: chaptersById.map(
                                    function ( opt ) {
                                        return { value: String( opt.value ), label: opt.label };
                                    }
                                ),
                            onChange: function ( val ) {
								set( { termId: parseInt( val, 10 ) || 0 } );
                            },
                            }
                        )
                    )
				);
				return previewBox( 'gk/map', 'Interaktive Verbandskarte', attrs, inspector );
			},
			save: function () {
				return null;
			},
        }
    );

    // 2. Termine
    registerBlock(
        'gk/events',
        {
			title: 'Termine',
			description: 'Zeigt die nächsten (oder vergangenen) Termine mit Datum, Uhrzeit und Ort.',
			icon: 'calendar-alt',
			category: 'neurg',
			keywords: [ 'termine', 'veranstaltungen', 'kalender', 'events' ],
			supports: { html: false, align: [ 'wide' ] },
			edit: function ( props ) {
				var attrs     = props.attributes;
				var set       = props.setAttributes;
				var inspector = el(
                    InspectorControls,
                    {},
                    el(
                        PanelBody,
                        { title: 'Termin-Filter', initialOpen: true },
                        el(
                            RangeControl,
                            {
								label: 'Anzahl der Termine',
								value: attrs.anzahl || 5,
								min: 1,
								max: 30,
								onChange: function ( val ) {
									set( { anzahl: val || 5 } );
								},
                            }
                        ),
                        el(
                            SelectControl,
                            {
								label: 'Gliederung',
								value: attrs.zuordnung || '',
								options: chaptersBySlug,
								onChange: function ( val ) {
									set( { zuordnung: val } );
								},
                            }
                        ),
                        el(
                            SelectControl,
                            {
								label: 'Termin-Kategorie',
								value: attrs.kategorie || '',
								options: eventCategories,
								onChange: function ( val ) {
									set( { kategorie: val } );
								},
                            }
                        ),
                        el(
                            ToggleControl,
                            {
								label: 'Vergangene Termine anzeigen',
								checked: Boolean( attrs.vergangen ),
								onChange: function ( val ) {
									set( { vergangen: val } );
								},
                            }
                        )
                    )
				);
				return previewBox( 'gk/events', 'Termine', attrs, inspector );
			},
			save: function () {
				return null;
			},
        }
    );

    // 3. Team / Ansprechpersonen
    registerBlock(
        'gk/team',
        {
			title: 'Team & Personen',
			description: 'Zeigt Personen und Ansprechpartner:innen einer Gliederung oder Abteilung.',
			icon: 'groups',
			category: 'neurg',
			keywords: [ 'team', 'personen', 'vorstand', 'fraktion', 'ansprechpartner' ],
			supports: { html: false, align: [ 'wide' ] },
			edit: function ( props ) {
				var attrs      = props.attributes;
				var set        = props.setAttributes;
				var abtChoices = [ { value: '', label: '— Alle Personen der Gliederung —' } ].concat(
                    abteilungen.filter(
                        function ( o ) {
                            return o.value !== '';
                        }
                    )
				);
				var inspector  = el(
                    InspectorControls,
                    {},
                    el(
                        PanelBody,
                        { title: 'Team-Auswahl', initialOpen: true },
                        el(
                            SelectControl,
                            {
								label: 'Gliederung',
								value: attrs.zuordnung || '',
								options: chaptersBySlug,
								onChange: function ( val ) {
									set( { zuordnung: val } );
								},
                            }
                        ),
                        el(
                            SelectControl,
                            {
								label: 'Abteilung (optional)',
								value: attrs.slug || '',
								options: abtChoices,
								onChange: function ( val ) {
									set( { slug: val } );
								},
                            }
                        ),
                        el(
                            RangeControl,
                            {
								label: 'Maximale Anzahl (0 = alle)',
								value: attrs.limit || 0,
								min: 0,
								max: 50,
								onChange: function ( val ) {
									set( { limit: val || 0 } );
								},
                            }
                        )
                    )
				);
				return previewBox( 'gk/team', 'Team & Personen', attrs, inspector );
			},
			save: function () {
				return null;
			},
        }
    );

    // 4. Untergliederungen
    registerBlock(
        'gk/chapters',
        {
			title: 'Untergliederungen',
			description: 'Zeigt eine übersichtliche Karten-Liste aller direkt untergeordneten Gliederungen.',
			icon: 'networking',
			category: 'neurg',
			keywords: [ 'ortsverbände', 'gliederungen', 'untergliederungen', 'arbeitsgruppen', 'ebenen' ],
			supports: { html: false, align: [ 'wide' ] },
			edit: function ( props ) {
				var attrs     = props.attributes;
				var set       = props.setAttributes;
				var inspector = el(
                    InspectorControls,
                    {},
                    el(
                        PanelBody,
                        { title: 'Gliederungen', initialOpen: true },
                        el(
                            SelectControl,
                            {
								label: 'Übergeordnete Gliederung',
								value: String( attrs.parentId || 0 ),
								options: chaptersById.map(
                                    function ( opt ) {
                                        return { value: String( opt.value ), label: opt.label };
                                    }
                                ),
                            onChange: function ( val ) {
								set( { parentId: parseInt( val, 10 ) || 0 } );
                            },
                            }
                        ),
                        el(
                            SelectControl,
                            {
								label: 'Anzeige-Filter',
								value: attrs.mode || 'all',
								options: [
								{ value: 'all', label: 'Alle Untergliederungen' },
								{ value: 'ov', label: 'Nur Verbände / Gliederungen' },
								{ value: 'ortsgruppe', label: 'Nur Ortsgruppen' },
								],
								onChange: function ( val ) {
									set( { mode: val } );
								},
                            }
                        )
                    )
				);
				return previewBox( 'gk/chapters', 'Untergliederungen', attrs, inspector );
			},
			save: function () {
				return null;
			},
        }
    );

    // 5. Kontaktformular
    registerBlock(
        'gk/contact-form',
        {
			title: 'Kontaktformular',
			description: 'DSGVO-konformes Kontaktformular mit automatischem Spam-Schutz und Datenschutz-Hinweis.',
			icon: 'email-alt',
			category: 'neurg',
			keywords: [ 'kontakt', 'formular', 'nachricht', 'email' ],
			supports: { html: false },
			edit: function ( props ) {
				var attrs     = props.attributes;
				var set       = props.setAttributes;
				var inspector = el(
                    InspectorControls,
                    {},
                    el(
                        PanelBody,
                        { title: 'Formular-Einstellungen', initialOpen: true },
                        el(
                            TextControl,
                            {
								label: 'Standard-Betreff (optional)',
								value: attrs.betreff || '',
								onChange: function ( val ) {
									set( { betreff: val } );
								},
                            }
                        ),
                        el(
                            ToggleControl,
                            {
								label: 'Newsletter-Anmeldung anbieten',
								checked: Boolean( attrs.newsletter ),
								onChange: function ( val ) {
									set( { newsletter: val } );
								},
                            }
                        )
                    )
				);
				return previewBox( 'gk/contact-form', 'Kontaktformular', attrs, inspector );
			},
			save: function () {
				return null;
			},
        }
    );

    // 6. Newsletter-Anmeldung
    registerBlock(
        'gk/newsletter',
        {
			title: 'Newsletter-Anmeldung',
			description: 'Formular zur unkomplizierten Anmeldung für den Newsletter des Verbands.',
			icon: 'megaphone',
			category: 'neurg',
			keywords: [ 'newsletter', 'rundbrief', 'anmelden', 'abo' ],
			supports: { html: false },
			edit: function ( props ) {
				return previewBox( 'gk/newsletter', 'Newsletter-Anmeldung', props.attributes, null );
			},
			save: function () {
				return null;
			},
        }
    );

    // 7. Spenden & Spendenbalken
    registerBlock(
        'gk/donation',
        {
			title: 'Spenden / Spendenbalken',
			description: 'Zeigt die konfigurierte Spendenbox (Bankdaten & QR-Code) oder einen Spendenbalken.',
			icon: 'heart',
			category: 'neurg',
			keywords: [ 'spenden', 'spendenbalken', 'unterstützen', 'finanzen' ],
			supports: { html: false },
			edit: function ( props ) {
				var attrs     = props.attributes;
				var set       = props.setAttributes;
				var inspector = el(
                    InspectorControls,
                    {},
                    el(
                        PanelBody,
                        { title: 'Spenden-Darstellung', initialOpen: true },
                        el(
                            SelectControl,
                            {
								label: 'Modus',
								value: attrs.mode || 'block',
								options: [
								{ value: 'block', label: 'Spendenbox (aus Verband-Einstellungen)' },
								{ value: 'bar', label: 'Spendenbalken (Fortschritt)' },
								],
								onChange: function ( val ) {
									set( { mode: val } );
								},
                            }
                        ),
                        attrs.mode === 'bar'
                        ? el(
                            TextControl,
                            {
								label: 'Spendenziel (€)',
								type: 'number',
								value: String( attrs.ziel || 1000 ),
								onChange: function ( val ) {
									set( { ziel: parseInt( val, 10 ) || 0 } );
								},
							}
                        )
                        : null,
                        attrs.mode === 'bar'
                        ? el(
                            TextControl,
                            {
								label: 'Aktueller Stand (€)',
								type: 'number',
								value: String( attrs.aktuell || 0 ),
								onChange: function ( val ) {
									set( { aktuell: parseInt( val, 10 ) || 0 } );
								},
							}
                        )
                        : null,
                        attrs.mode === 'bar'
                        ? el(
                            TextControl,
                            {
								label: 'Beschriftung (optional)',
								value: attrs.label || '',
								onChange: function ( val ) {
									set( { label: val } );
								},
							}
                        )
                        : null
                    )
				);
				return previewBox(
                    'gk/donation',
                    attrs.mode === 'bar' ? 'Spendenbalken' : 'Spendenbox',
                    attrs,
                    inspector
				);
			},
			save: function () {
				return null;
			},
        }
    );
} )();
