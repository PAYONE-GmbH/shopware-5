{extends file="parent:backend/index/header.tpl"}
{block name="backend/base/header/javascript" append}
    <script type="text/javascript">
        (function () {
            var notice = {$moptPayoneUpdateNotice},
                attempts = 0;

            function show() {
                var ready = window.Shopware && Shopware.Notification
                    && typeof Shopware.Notification.createStickyGrowlMessage === 'function'
                    && Shopware.app && Shopware.app.Application;

                if (!ready) {
                    if (++attempts < 120) {
                        window.setTimeout(show, 500);
                    }
                    return;
                }

                Shopware.Notification.createStickyGrowlMessage({
                    title: notice.title,
                    text: notice.text,
                    width: 400,
                    btnDetail: {
                        text: notice.linkText,
                        link: notice.url,
                        target: '_blank'
                    }
                }, 'MoptPaymentPayone');
            }

            window.setTimeout(show, 1500);
        })();
    </script>
{/block}
