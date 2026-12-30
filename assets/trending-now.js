/**
 * Trending Now Widget Script
 *
 * Instant accessible tab switching with zero artificial delay.
 *
 * @package Trending_Now
 */

(function () {
    'use strict';

    function initTabs() {
        var containers = document.querySelectorAll('.trending-now-container');

        containers.forEach(function (container) {
            var tabs = container.querySelectorAll('.trending-now-tab');
            var panels = container.querySelectorAll('.trending-now-panel');

            tabs.forEach(function (tab) {
                tab.addEventListener('click', function (e) {
                    e.preventDefault();
                    if (this.classList.contains('active')) return;

                    var period = this.getAttribute('data-period');

                    tabs.forEach(function (t) {
                        var isActive = (t === tab);
                        t.classList.toggle('active', isActive);
                        t.setAttribute('aria-selected', isActive ? 'true' : 'false');
                    });

                    panels.forEach(function (panel) {
                        var isTarget = (panel.getAttribute('data-panel') === period);
                        panel.classList.toggle('active', isTarget);
                        panel.hidden = !isTarget;
                    });
                });
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initTabs);
    } else {
        initTabs();
    }
})();
