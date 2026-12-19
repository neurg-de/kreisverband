/**
 * Event Sidebar Panel – Termin-Details in the Block Editor document sidebar.
 *
 * Replaces the classic meta box (which ends up at the very bottom of the page)
 * with a PluginDocumentSettingPanel so event fields are immediately visible.
 * Validates start date and date order before publishing so non-technical editors
 * never publish an event that silently disappears from the calendar.
 *
 * @package Neurg_Kreisverband
 */

( function () {
    var el                         = wp.element.createElement;
    var Fragment                   = wp.element.Fragment;
    var useEffect                  = wp.element.useEffect;
    var registerPlugin             = wp.plugins.registerPlugin;
    var PluginDocumentSettingPanel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
    var useSelect                  = wp.data.useSelect;
    var useDispatch                = wp.data.useDispatch;
    var TextControl                = wp.components.TextControl;
    var CheckboxControl            = wp.components.CheckboxControl;
    var Notice                     = wp.components.Notice;

    if ( ! PluginDocumentSettingPanel ) {
        return;
    }

    function EventSidebarPanel() {
        var postType = useSelect(
            function ( select ) {
                return select( 'core/editor' ).getCurrentPostType();
            },
            []
        );

        var meta = useSelect(
            function ( select ) {
                return select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
            },
            []
        );

        var editorActions = useDispatch( 'core/editor' );
        var editPost      = editorActions.editPost;
        var lockSaving    = editorActions.lockPostSaving;
        var unlockSaving  = editorActions.unlockPostSaving;

        var startDate    = ( meta.gk_event_start_date || '' ).trim();
        var endDate      = ( meta.gk_event_end_date || '' ).trim();
        var isAllDay     = meta.gk_event_all_day === '1';
        var missingStart = ! startDate;
        var invalidOrder = Boolean( startDate && endDate && endDate < startDate );

        useEffect(
            function () {
                if ( postType !== 'gk_event' || ! lockSaving || ! unlockSaving ) {
                    return;
                }
                if ( missingStart ) {
                    lockSaving( 'gk-event-date' );
                } else {
                    unlockSaving( 'gk-event-date' );
                }
                if ( invalidOrder ) {
                    lockSaving( 'gk-event-date-order' );
                } else {
                    unlockSaving( 'gk-event-date-order' );
                }
                return function () {
                    unlockSaving( 'gk-event-date' );
                    unlockSaving( 'gk-event-date-order' );
                };
            },
            [ postType, missingStart, invalidOrder, lockSaving, unlockSaving ]
        );

        if ( postType !== 'gk_event' ) {
            return null;
        }

        function setMeta( key, value ) {
            var update    = {};
            update[ key ] = value;
            editPost( { meta: update } );
        }

        return el(
            Fragment,
            {},
            el(
                PluginDocumentSettingPanel,
                {
                    name: 'gk-event-datetime',
                    title: 'Datum & Zeit',
                },
                missingStart
                    ? el(
                        Notice,
                        { status: 'warning', isDismissible: false },
                        'Bitte gib zuerst ein Startdatum an. Ohne Datum erscheint der Termin nicht im Kalender.'
                    )
                    : null,
                invalidOrder
                    ? el(
                        Notice,
                        { status: 'error', isDismissible: false },
                        'Das Enddatum darf nicht vor dem Startdatum liegen.'
                    )
                    : null,
                el(
                    TextControl,
                    {
                        label: 'Startdatum (Pflichtfeld)',
                        type: 'date',
                        value: startDate,
                        onChange: function ( v ) {
                            setMeta( 'gk_event_start_date', v );
                        },
                        required: true,
                    }
                ),
                el(
                    CheckboxControl,
                    {
                        label: 'Ganztägig (ohne Uhrzeit)',
                        checked: isAllDay,
                        onChange: function ( v ) {
                            setMeta( 'gk_event_all_day', v ? '1' : '0' );
                        },
                    }
                ),
                el(
                    TextControl,
                    {
                        label: 'Startzeit',
                        type: 'time',
                        value: meta.gk_event_start_time || '',
                        disabled: isAllDay,
                        help: isAllDay ? 'Bei ganztägigen Terminen nicht nötig.' : 'z. B. 19:00',
                        onChange: function ( v ) {
                            setMeta( 'gk_event_start_time', v );
                        },
                    }
                ),
                el(
                    TextControl,
                    {
                        label: 'Enddatum (optional)',
                        type: 'date',
                        value: endDate,
                        min: startDate || undefined,
                        onChange: function ( v ) {
                            setMeta( 'gk_event_end_date', v );
                        },
                    }
                ),
                el(
                    TextControl,
                    {
                        label: 'Endzeit (optional)',
                        type: 'time',
                        value: meta.gk_event_end_time || '',
                        disabled: isAllDay,
                        onChange: function ( v ) {
                            setMeta( 'gk_event_end_time', v );
                        },
                    }
                )
            ),
            el(
                PluginDocumentSettingPanel,
                {
                    name: 'gk-event-location',
                    title: 'Ort & Veranstalter',
                },
                el(
                    TextControl,
                    {
                        label: 'Ort',
                        value: meta.gk_event_location || '',
                        onChange: function ( v ) {
                            setMeta( 'gk_event_location', v );
                        },
                        help: 'z. B. „Rathaus Musterstadt“ oder „Online“',
                    }
                ),
                el(
                    TextControl,
                    {
                        label: 'Adresse',
                        value: meta.gk_event_address || '',
                        onChange: function ( v ) {
                            setMeta( 'gk_event_address', v );
                        },
                        help: 'Straße, PLZ Ort',
                    }
                ),
                el(
                    TextControl,
                    {
                        label: 'Veranstalter',
                        value: meta.gk_event_organizer || '',
                        onChange: function ( v ) {
                            setMeta( 'gk_event_organizer', v );
                        },
                    }
                ),
                el(
                    TextControl,
                    {
                        label: 'Link (optional)',
                        type: 'url',
                        value: meta.gk_event_url || '',
                        onChange: function ( v ) {
                            setMeta( 'gk_event_url', v );
                        },
                        help: 'Externer Link zur Anmeldung oder Videokonferenz',
                    }
                )
            )
        );
    }

    registerPlugin(
        'gk-event-sidebar',
        {
            render: EventSidebarPanel,
            icon: 'calendar-alt',
        }
    );
} )();
