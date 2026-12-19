/**
 * Neurg Kreisverband – Main Scripts
 *
 * @package Neurg_Kreisverband
 */

(function ($) {
    'use strict';

    // ── Mobile Navigation Toggle ────────────────────────────────────────────

    var $mobileNav = $( '#nav-mobile' );
    var $body      = $( 'body' );
    var $hamburger = $( '.switch-menu' );
    var $opener    = $( '.header-mobile .switch-menu' );

    function setMobileNav(open) {
        $mobileNav.toggleClass( 'is-open', open );
        $body.toggleClass( 'nav-open', open );
        $opener.attr( 'aria-expanded', open ? 'true' : 'false' );
        if (open) {
            var $first = $mobileNav.find( '.nav-mobile-view' ).find( 'a, button, input' ).filter( ':visible' ).first();
            if ($first.length) {
                $first.focus();
            }
        } else {
            $opener.focus();
        }
    }

    $hamburger.on(
        'click',
        function (e) {
			e.preventDefault();
			setMobileNav( ! $mobileNav.hasClass( 'is-open' ) );
		}
    );

    $( '.mobile-overlay' ).on(
        'click',
        function () {
			setMobileNav( false );
		}
    );

    // Escape closes the drawer; Tab cycles inside it while it is open.
    $( document ).on(
        'keydown.gkMobileNav',
        function (e) {
			if ( ! $mobileNav.hasClass( 'is-open' )) {
				return;
			}
			if (e.key === 'Escape') {
				setMobileNav( false );
				return;
			}
			if (e.key !== 'Tab') {
				return;
			}
			var $focusable = $mobileNav.find( '.nav-mobile-view' ).find( 'a[href], button, input, select, textarea' ).filter( ':visible' );
			if ( ! $focusable.length) {
				return;
			}
			var first = $focusable[0];
			var last  = $focusable[$focusable.length - 1];
			if (e.shiftKey && document.activeElement === first) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && document.activeElement === last) {
				e.preventDefault();
				first.focus();
			}
		}
    );

    // Leaving the mobile layout closes the drawer so no stale scroll lock remains.
    if (window.matchMedia) {
        var desktopMq      = window.matchMedia( '(min-width: 768px)' );
        var onDesktopMatch = function (mq) {
            if (mq.matches && $mobileNav.hasClass( 'is-open' )) {
                $mobileNav.removeClass( 'is-open' );
                $body.removeClass( 'nav-open' );
                $opener.attr( 'aria-expanded', 'false' );
            }
        };
        if (desktopMq.addEventListener) {
            desktopMq.addEventListener( 'change', onDesktopMatch );
        } else if (desktopMq.addListener) {
            desktopMq.addListener( onDesktopMatch );
        }
    }

    // ── Priority+ Navigation (overflow → "Mehr" dropdown) ────────────────────

    (function () {
        var navs = document.querySelectorAll( '#nav-desktop nav.nav-main, #nav-flyin nav.nav-main' );
        if ( ! navs.length) {
			return;
        }

        navs.forEach(
            function (nav) {
				var ul = nav.querySelector( ':scope > ul' ) || nav.querySelector( ':scope > .nav-fallback > ul' );
				if ( ! ul) {
					return;
				}

				// Create "Mehr" list item with dropdown.
				var moreLi       = document.createElement( 'li' );
				moreLi.className = 'gk-nav-more';
				moreLi.innerHTML = '<button type="button" aria-expanded="false">Mehr</button><ul></ul>';
				var moreBtn      = moreLi.querySelector( 'button' );
				var moreUl       = moreLi.querySelector( 'ul' );

				ul.appendChild( moreLi );

				// Toggle dropdown.
				moreBtn.addEventListener(
                    'click',
                    function (e) {
                        e.stopPropagation();
                        var open = moreUl.classList.toggle( 'is-open' );
                        moreBtn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
                    }
				);

				// Close on outside click.
				document.addEventListener(
                    'click',
                    function () {
                        moreUl.classList.remove( 'is-open' );
                        moreBtn.setAttribute( 'aria-expanded', 'false' );
                    }
				);

				// Close when keyboard focus leaves the dropdown.
				moreLi.addEventListener(
                    'focusout',
                    function (e) {
                        if ( ! moreLi.contains( e.relatedTarget )) {
                            moreUl.classList.remove( 'is-open' );
                            moreBtn.setAttribute( 'aria-expanded', 'false' );
                        }
                    }
				);

				// Close on Escape.
				moreLi.addEventListener(
                    'keydown',
                    function (e) {
                        if (e.key === 'Escape') {
                            moreUl.classList.remove( 'is-open' );
                            moreBtn.setAttribute( 'aria-expanded', 'false' );
                            moreBtn.focus();
                        }
                    }
				);

				// Collect original items (excluding the "Mehr" item itself).
				var items         = [];
				var children      = ul.children;
				var childrenCount = children.length;
				for (var i = 0; i < childrenCount; i++) {
					if (children[i] !== moreLi) {
						items.push( children[i] );
					}
				}

				function reflow() {
					// Skip if nav is not visible (e.g. #nav-flyin before scroll).
					if (nav.offsetWidth === 0) {
						return;
					}

					// Reset: show all items, clear overflow list.
					var itemsCount = items.length;
					for (var i = 0; i < itemsCount; i++) {
						items[i].classList.remove( 'gk-nav-hidden' );
					}
					moreUl.innerHTML     = '';
					moreLi.style.display = 'none';

					// Measure available width.
					var navWidth = nav.getBoundingClientRect().width;
					// Sum widths of all sibling elements (logo, kv-back, OV nav, etc.)
					// that are NOT the main menu <ul> / .nav-fallback.
					var usedByOthers  = 0;
					var ulContainer   = ul.parentElement.classList.contains( 'nav-fallback' ) ? ul.parentElement : ul;
					var siblings      = nav.children;
					var siblingsCount = siblings.length;
					for (var j = 0; j < siblingsCount; j++) {
						var sib = siblings[j];
						if (sib === ulContainer) {
							continue; // skip the main menu list.
						}
						if (sib.offsetWidth === 0) {
							continue; // skip hidden elements (e.g. screen-reader headings).
						}
						var style     = window.getComputedStyle( sib );
						usedByOthers += sib.getBoundingClientRect().width
                        + parseFloat( style.marginLeft ) + parseFloat( style.marginRight );
					}

					var available = navWidth - usedByOthers;
					var moreWidth = 90; // reserve space for "Mehr" button.

					// Measure each item.
					var totalWidth = 0;
					var breakIndex = -1;
					var itemsCount = items.length;
					for (var i = 0; i < itemsCount; i++) {
						totalWidth += items[i].getBoundingClientRect().width;
						if (totalWidth > available - moreWidth) {
							breakIndex = i;
							break;
						}
					}

					// If everything fits, no need for "Mehr".
					if (breakIndex === -1) {
						// Double check: does everything really fit without "Mehr" reserve?
						if (totalWidth <= available) {
							return;
						}
						breakIndex = items.length - 1;
					}

					// Move overflowing items to dropdown (preserve submenus so nested pages stay reachable).
					moreLi.style.display = '';
					var itemsCount       = items.length;
					for (var i = breakIndex; i < itemsCount; i++) {
						items[i].classList.add( 'gk-nav-hidden' );
						var clone = items[i].cloneNode( true );
						clone.classList.remove( 'gk-nav-hidden' );
						clone.removeAttribute( 'id' );
						moreUl.appendChild( clone );
					}
				}

				// Initial layout and resize handling.
				reflow();
				var resizeTimer;
				window.addEventListener(
                    'resize',
                    function () {
                        clearTimeout( resizeTimer );
                        resizeTimer = setTimeout( reflow, 100 );
                    }
				);

				// Expose reflow for deferred navs (fly-in).
				nav._gkReflow = reflow;
			}
        );
    })();

    // ── Sticky Fly-in Navigation ────────────────────────────────────────────

    var $flyinNav   = $( '#nav-flyin' );
    var flyinOffset = 300;

    $( window ).on(
        'scroll',
        function () {
			var scrollTop = $( this ).scrollTop();

			// Show/hide fly-in nav.
			if (scrollTop > flyinOffset) {
				var wasHidden = ! $flyinNav.hasClass( 'is-visible' );
				$flyinNav.addClass( 'is-visible' );
				// Trigger Priority+ reflow on first show.
				if (wasHidden) {
					var flyinNavEl = $flyinNav.find( 'nav.nav-main' )[0];
					if (flyinNavEl && flyinNavEl._gkReflow) {
						flyinNavEl._gkReflow();
					}
				}
			} else {
				$flyinNav.removeClass( 'is-visible' );
			}

			// Show/hide back-to-top.
			if (scrollTop > 600) {
				$( '.back-to-top' ).addClass( 'visible' );
			} else {
				$( '.back-to-top' ).removeClass( 'visible' );
			}
		}
    );

    // ── Context social bar: hide while the footer (same links) is visible ──

    (function () {
        var bar    = document.querySelector( '.gk-social-bar' );
        var footer = document.getElementById( 'footer' );
        if ( ! bar || ! footer || ! ('IntersectionObserver' in window)) {
            return;
        }
        new IntersectionObserver(
            function (entries) {
				bar.classList.toggle( 'is-hidden', entries[0].isIntersecting );
			}
        ).observe( footer );
    })();

    // ── Back to Top ─────────────────────────────────────────────────────────

    $( '.back-to-top' ).on(
        'click',
        function (e) {
			e.preventDefault();
			$( 'html, body' ).animate( { scrollTop: 0 }, reduceMotion ? 0 : 400 );
		}
    );

    // ── Smooth scroll for anchor links ──────────────────────────────────────

    var reduceMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

    $( 'a[href^="#"]' ).not( '.gk-lightbox-close, .suche a, .switch-menu, .back-to-top, .search-desktop a' ).on(
        'click',
        function (e) {
			var href = this.getAttribute( 'href' );
			if ( ! href || href === '#' || ! /^#[A-Za-z][\w:.-]*$/.test( href )) {
				return;
			}
			var target = document.getElementById( href.slice( 1 ) );
			if ( ! target) {
				return;
			}
			e.preventDefault();
			var focusTarget = function () {
				if ( ! target.hasAttribute( 'tabindex' ) && ! /^(A|BUTTON|INPUT|SELECT|TEXTAREA)$/.test( target.tagName )) {
					target.setAttribute( 'tabindex', '-1' );
				}
				target.focus( { preventScroll: true } );
			};
			if (reduceMotion) {
				window.scrollTo( 0, $( target ).offset().top - 60 );
				focusTarget();
				return;
			}
			$( 'html, body' ).stop().animate(
				{
					scrollTop: $( target ).offset().top - 60
				},
				400,
				focusTarget
			);
		}
    );

    // ── Desktop Search Toggle ──────────────────────────────────────────────

    var $searchPanel   = $( '.search-desktop' );
    var $searchTrigger = null;
    $( 'li.suche > a' ).attr( { 'aria-expanded': 'false', 'aria-controls': 'suche' } );
    $( document ).on(
        'click',
        'li.suche > a',
        function (e) {
			e.preventDefault();
			$searchPanel.toggleClass( 'is-open' );
			var open = $searchPanel.hasClass( 'is-open' );
			$( 'li.suche > a' ).attr( 'aria-expanded', open ? 'true' : 'false' );
			if (open) {
				$searchTrigger = $( this );
				$searchPanel.find( '.seachphrase' ).focus();
			}
		}
    );

    function closeSearchPanel() {
        $searchPanel.removeClass( 'is-open' );
        $( 'li.suche > a' ).attr( 'aria-expanded', 'false' );
        if ($searchTrigger) {
            $searchTrigger.focus();
        }
    }

    // Close search when the X link inside is clicked, or on Escape.
    $searchPanel.find( 'a[href="#header"]' ).on(
        'click',
        function (e) {
			e.preventDefault();
			closeSearchPanel();
		}
    );
    $searchPanel.on(
        'keydown',
        function (e) {
			if (e.key === 'Escape') {
				closeSearchPanel();
			}
		}
    );

    // ── OnePageNav for Story pages ──────────────────────────────────────────

    var $inhaltvz = $( '.inhaltvz a' );
    if ($inhaltvz.length) {
        $inhaltvz.on(
            'click',
            function (e) {
				var href = $( this ).attr( 'href' );
				if (href && href.charAt( 0 ) === '#') {
					var $target = $( href );
					if ($target.length) {
						e.preventDefault();
						$( 'html, body' ).animate( { scrollTop: $target.offset().top - 80 }, 600 );
					}
				}
			}
        );
    }

    // ── Lightbox for images ─────────────────────────────────────────────────

    // Auto-detect linked images in content and add accessible lightbox behavior.
    var $lightboxLinks = $( '.entry-content a[href$=".jpg"], .entry-content a[href$=".jpeg"], .entry-content a[href$=".png"], .entry-content a[href$=".gif"], .entry-content a[href$=".webp"]' );

    if ($lightboxLinks.length) {
        var $overlay = $(
            '<div class="gk-lightbox-overlay" role="dialog" aria-modal="true" aria-label="Bildansicht" style="display:none">' +
            '<button type="button" class="gk-lightbox-close" aria-label="Bildansicht schließen">&times;</button>' +
            '<img class="gk-lightbox-img" src="" alt="" />' +
            '<p class="gk-lightbox-caption"></p>' +
            '</div>'
        ).appendTo( 'body' );

        var $lbImg     = $overlay.find( '.gk-lightbox-img' );
        var $lbCaption = $overlay.find( '.gk-lightbox-caption' );
        var $lbClose   = $overlay.find( '.gk-lightbox-close' );
        var $lbTrigger = null;

        function closeLightbox() {
            $overlay.fadeOut( reduceMotion ? 0 : 200 );
            $body.css( 'overflow', '' );
            if ($lbTrigger) {
                $lbTrigger.focus();
                $lbTrigger = null;
            }
        }

        $lightboxLinks.on(
            'click',
            function (e) {
				e.preventDefault();
				$lbTrigger = $( this );
				var href   = $( this ).attr( 'href' );
				var title  = $( this ).find( 'img' ).attr( 'alt' ) || $( this ).attr( 'title' ) || '';
				$lbImg.attr( 'src', href ).attr( 'alt', title );
				$lbCaption.text( title );
				$overlay.fadeIn(
                    reduceMotion ? 0 : 200,
                    function () {
						$lbClose.focus();
					}
                );
				$body.css( 'overflow', 'hidden' );
			}
        );

        $overlay.on(
            'click',
            function (e) {
				if (e.target === this || $( e.target ).hasClass( 'gk-lightbox-close' )) {
					closeLightbox();
				}
			}
        );

        $( document ).on(
            'keydown',
            function (e) {
				if ( ! $overlay.is( ':visible' )) {
					return;
				}
				if (e.key === 'Escape') {
					e.preventDefault();
					closeLightbox();
				} else if (e.key === 'Tab') {
					e.preventDefault();
					$lbClose.focus();
				}
			}
        );
    }

    // ── Kreiskarte: Label Hover Sync (multi-map safe) ───────────────────────
    // Polygon and label are in different SVG groups, so CSS :hover siblings
    // don't work. Sync via JS scoped to the nearest .gk-map-svg container.

    $( document )
        .on(
            'mouseenter focusin',
            '.gk-map-svg .gk-map-municipalities a[data-ov-slug]',
            function () {
				var slug = $( this ).attr( 'data-ov-slug' );
				$( this ).closest( '.gk-map-svg' ).find( '.gk-map-labels text[data-slug="' + slug + '"]' ).addClass( 'kk-label--hover' );
			}
        )
        .on(
            'mouseleave focusout',
            '.gk-map-svg .gk-map-municipalities a[data-ov-slug]',
            function () {
				var slug = $( this ).attr( 'data-ov-slug' );
				$( this ).closest( '.gk-map-svg' ).find( '.gk-map-labels text[data-slug="' + slug + '"]' ).removeClass( 'kk-label--hover' );
			}
        );

    // ── Social Share: Copy-Link Button ──────────────────────────────────────

    $( document ).on(
        'click',
        '.share-copy',
        function () {
            var btn       = this;
            var url       = btn.getAttribute( 'data-copy-url' ) || window.location.href;
            var labelEl   = btn.querySelector( '.share-copy__label' );
            var origLabel = labelEl ? labelEl.textContent : '';
            var onSuccess = function () {
                btn.classList.add( 'is-copied' );
                if (labelEl) {
                    labelEl.textContent = 'Link kopiert!';
                }
                setTimeout(
                    function () {
                        btn.classList.remove( 'is-copied' );
                        if (labelEl) {
                                labelEl.textContent = origLabel;
                        }
                    },
                    2500
                );
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText( url ).then( onSuccess ).catch( function () {} );
            } else {
                var ta   = document.createElement( 'textarea' );
                ta.value = url;
                ta.setAttribute( 'readonly', '' );
                ta.style.position = 'fixed';
                ta.style.left     = '-9999px';
                document.body.appendChild( ta );
                ta.select();
                try {
                    document.execCommand( 'copy' );
                    onSuccess();
                } catch (err) {
				}
                document.body.removeChild( ta );
            }
        }
    );

    // ── Mobile Subpage Nav: collapse <details> by default on narrow screens ─

    if (window.innerWidth < 768) {
        $( '.subpage__nav-details' ).removeAttr( 'open' );
    }

    // ── Responsive Tabs ─────────────────────────────────────────────────────

    if (typeof RESPONSIVEUI !== 'undefined' && RESPONSIVEUI.responsiveTabs) {
        RESPONSIVEUI.responsiveTabs();
    }

    // ── Sticky "Suchst du deinen Ortsverband?" bar ─────────────────────────
    // Shows when the user is above the Kreiskarte section, hides once they
    // scroll into or past it.

    (function () {
        var stickyBar  = document.getElementById( 'gk-sticky-ov' );
        var ovsSection = document.getElementById( 'ovs' );
        if ( ! stickyBar || ! ovsSection) {
			return;
        }

        // Small delay so the hero is fully painted before we start observing.
        var hasScrolledPastHero = false;

        // Observer: fires when #ovs enters/exits the viewport.
        // rootMargin '0px 0px 100px 0px' expands the bottom edge so the
        // observer fires ~100px before the section scrolls into view,
        // preventing the sticky bar from overlapping the toolbar.
        var observer = new IntersectionObserver(
            function (entries) {
				entries.forEach(
                    function (entry) {
                        if ( ! entry.isIntersecting && hasScrolledPastHero) {
                            // Section is not in the (expanded) viewport —
                            // only show if section is below us, not above.
                            var rect = entry.boundingClientRect;
                            if (rect.top > 0) {
                                stickyBar.hidden = false;
                                stickyBar.offsetHeight;
                                stickyBar.classList.add( 'is-visible' );
                            } else {
                                stickyBar.classList.remove( 'is-visible' );
                            }
                        } else {
                            stickyBar.classList.remove( 'is-visible' );
                        }
                    }
				);
			},
            { threshold: 0, rootMargin: '0px 0px 100px 0px' }
        );

        observer.observe( ovsSection );

        // Don't show the bar until the user has scrolled past the hero.
        $( window ).on(
            'scroll.stickyov',
            function () {
				if ($( this ).scrollTop() > 200) {
					hasScrolledPastHero = true;
					// Re-check by triggering observer.
					observer.unobserve( ovsSection );
					observer.observe( ovsSection );
				}
			}
        );

        // When bar link is clicked, hide bar immediately.
        $( stickyBar ).find( 'a' ).on(
            'click',
            function () {
				stickyBar.classList.remove( 'is-visible' );
			}
        );
    })();

    // ── Kreiskarte: Search, Toggle, Bottom Sheet ───────────────────────────

    $( '.kreiskarte-responsive' ).each(
        function () {
			var $kr              = $( this );
			var $search          = $kr.find( '.gk-ov-search' );
			var $chips           = $kr.find( '.gk-ov-chip' );
			var $noResult        = $kr.find( '.gk-ov-no-results' );
			var $toggle          = $kr.find( '.gk-ov-toggle' );
			var $sheet           = $kr.find( '.gk-ov-sheet' );
			var hasMap           = $kr.attr( 'data-has-map' ) === '1';
			var isDesktopInit    = hasMap && window.innerWidth >= 768;
			var showingMap       = isDesktopInit;
			var wasMapBeforeFind = isDesktopInit;

			// Sync initial map/list state with viewport so toolbar & search work on desktop AND mobile.
			function toggleView(toMap) {
				toMap      = hasMap && Boolean( toMap );
				showingMap = toMap;
				$toggle.attr( 'aria-pressed', toMap ? 'true' : 'false' );
				$toggle.find( '.gk-ov-toggle__label' ).text(
                    toMap ? $toggle.data( 'label-list' ) : $toggle.data( 'label-map' )
				);
				$kr.toggleClass( 'gk-ov--map-active', toMap );
			}

			toggleView( showingMap );

			// Cross-level search filter (reveals deeper descendant chapters while typing).
			$search.on(
                'input',
                function () {
                    var q       = this.value.toLowerCase().trim();
                    var visible = 0;
                    $chips.each(
                        function () {
                            var $chip        = $( this );
                            var isDescendant = $chip.attr( 'data-descendant' ) === '1';
                            var name         = ( $chip.attr( 'data-ov-name' ) || '' ).toLowerCase();
                            var match        = q ? name.indexOf( q ) !== -1 : ! isDescendant;
                            $chip.prop( 'hidden', ! match );
                            $chip.toggle( match );
                            if (match) {
                                visible++;
                            }
                        }
                    );
                    $noResult.prop( 'hidden', visible > 0 );

                    if (q) {
                        if (showingMap) {
                            wasMapBeforeFind = true;
                            toggleView( false );
                        }
                    } else if (wasMapBeforeFind && ! showingMap) {
                        toggleView( true );
                    }
                }
			);

			$toggle.on(
                'click',
                function () {
                    wasMapBeforeFind = ! showingMap;
                    toggleView( ! showingMap );
                }
			);

			// Bottom sheet for mobile map taps.
			if ($sheet.length) {
				var isMobile     = function () {
					return window.innerWidth < 768; };
				var $sheetTitle  = $sheet.find( '.gk-ov-sheet__title' );
				var $sheetCta    = $sheet.find( '.gk-ov-sheet__cta' );
				var sheetTrigger = null;

				// Intercept SVG link clicks on mobile.
				$kr.on(
                    'click',
                    '.gk-ov-map-svg a[data-ov-name]',
                    function (e) {
                        // Keyboard activation and modified clicks retain native link behavior.
                        if ( ! isMobile() || (e.originalEvent && e.originalEvent.detail === 0) || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
                            return;
                        }

                        var name = $( this ).data( 'ov-name' );
                        var url  = $( this ).attr( 'href' );
                        if ( ! url || url === '#') {
                            return;
                        }
                        e.preventDefault();
                        sheetTrigger = this;

                        $sheetTitle.text( name );
                        $sheetCta.attr( 'href', url );
                        $sheet.prop( 'hidden', false );
                        // Trigger reflow then add active class for animation.
                        $sheet[0].offsetHeight;
                        $sheet.addClass( 'gk-ov-sheet--open' );
                        $body.css( 'overflow', 'hidden' );
                        $sheetCta[0].focus();
                    }
				);

				function closeSheet() {
					$sheet.removeClass( 'gk-ov-sheet--open' );
					$body.css( 'overflow', '' );
					if (sheetTrigger) {
						sheetTrigger.focus();
					}
					$sheet.prop( 'hidden', true );
					$sheetCta.removeAttr( 'href' );
				}

				$sheet.find( '.gk-ov-sheet__close, .gk-ov-sheet__backdrop' ).on( 'click', closeSheet );
				$( document ).on(
                    'keydown',
                    function (e) {
                        if ( ! $sheet.hasClass( 'gk-ov-sheet--open' )) {
                            return;
                        }
                        if (e.key === 'Escape') {
                            e.preventDefault();
                            closeSheet();
                        } else if (e.key === 'Tab') {
                            var first = $sheetCta[0];
                            var last  = $sheet.find( '.gk-ov-sheet__close' )[0];
                            if (e.shiftKey && document.activeElement === first) {
                                e.preventDefault();
                                last.focus();
                            } else if ( ! e.shiftKey && document.activeElement === last) {
                                e.preventDefault();
                                first.focus();
                            }
                        }
                    }
                );
			}
		}
    );

    // ── Personenliste: OV Filter Tabs ────────────────────────────────────

    $(
        function () {
			$( '.gk-abteilung' ).each(
                function () {
                    var $container = $( this );
                    var $buttons   = $container.find( '[data-filter]' );
                    var $cards     = $container.find( '.gk-abteilung__card' );
                    var $empty     = $container.find( '.gk-abteilung__empty' );

                    if ( ! $buttons.length) {
                        return;
                    }

                    $buttons.on(
                        'click',
                        function () {
                            var filter = $( this ).data( 'filter' );

                            // Update active state.
                            $buttons.removeClass( 'is-active' ).attr( 'aria-selected', 'false' ).attr( 'aria-pressed', 'false' );
                            $( this ).addClass( 'is-active' ).attr( 'aria-selected', 'true' ).attr( 'aria-pressed', 'true' );

                            // Toggle filtered class (hides OV labels when a specific OV is selected).
                            $container.toggleClass( 'gk-abteilung--filtered', filter !== 'all' );

                            // Filter cards.
                            var visible = 0;
                            $cards.each(
                                function () {
                                    var ov   = $( this ).data( 'ov' );
                                    var show = filter === 'all' || ov === filter;
                                    $( this ).prop( 'hidden', ! show );
                                    if (show) {
                                        visible++;
                                    }
                                }
                            );

                            $empty.prop( 'hidden', visible > 0 );
                        }
                    );
                }
			); }
    );

})( jQuery );
