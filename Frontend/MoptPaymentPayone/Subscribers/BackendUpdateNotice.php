<?php

namespace Shopware\Plugins\MoptPaymentPayone\Subscribers;

use Enlight\Event\SubscriberInterface;

/**
 * Shows a Shopware growl notification in the backend when a newer
 * PAYONE plugin release is available.
 */
class BackendUpdateNotice implements SubscriberInterface
{
    const SNIPPET_NAMESPACE = 'backend/MoptPaymentPayone/updateNotice';

    /**
     * @var \Shopware\Components\DependencyInjection\Container
     */
    private $container;

    /**
     * @var string
     */
    private $pluginPath;

    /**
     * @param \Shopware\Components\DependencyInjection\Container $container
     * @param string $pluginPath
     */
    public function __construct(\Shopware\Components\DependencyInjection\Container $container, $pluginPath)
    {
        $this->container = $container;
        $this->pluginPath = $pluginPath;
    }

    /**
     * @return array
     */
    public static function getSubscribedEvents()
    {
        return [
            'Enlight_Controller_Action_PostDispatchSecure_Backend_Index' => 'onPostDispatchBackendIndex',
        ];
    }

    /**
     * @param \Enlight_Controller_ActionEventArgs $args
     */
    public function onPostDispatchBackendIndex(\Enlight_Controller_ActionEventArgs $args)
    {
        try {
            $subject = $args->getSubject();
            $request = $subject->Request();

            if (strtolower($request->getActionName()) !== 'index' || !$this->isBackendUserLoggedIn()) {
                return;
            }

            $checker = new \Mopt_PayoneUpdateChecker($this->getCache());
            $update = $checker->getAvailableUpdate($this->getInstalledVersion());
            if ($update === null) {
                return;
            }

            $snippets = $this->container->get('snippets')->getNamespace(self::SNIPPET_NAMESPACE);
            $notice = [
                'title' => $snippets->get('title', 'PAYONE Plugin: Update verfügbar'),
                'text' => sprintf(
                    $snippets->get(
                        'text',
                        'Installiert ist Version %1$s, die aktuelle Version ist %2$s. Bitte aktualisieren Sie das PAYONE Plugin.'
                    ),
                    htmlspecialchars($update['installed'], ENT_QUOTES, 'UTF-8'),
                    htmlspecialchars($update['latest'], ENT_QUOTES, 'UTF-8')
                ),
                'linkText' => $snippets->get('linkText', 'Zum Release'),
                'url' => $update['url'],
            ];

            $view = $subject->View();
            $view->addTemplateDir($this->pluginPath . 'Views/');
            $view->assign(
                'moptPayoneUpdateNotice',
                json_encode($notice, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
            );
            $view->extendsTemplate('backend/mopt_payone_update_notice/header.tpl');
        } catch (\Throwable $e) {
            // the update notice must never break the backend
        }
    }

    /**
     * @return bool
     */
    private function isBackendUserLoggedIn()
    {
        if (!$this->container->has('auth')) {
            return false;
        }

        return (bool) $this->container->get('auth')->hasIdentity();
    }

    /**
     * @return \Zend_Cache_Core|null
     */
    private function getCache()
    {
        return $this->container->has('cache') ? $this->container->get('cache') : null;
    }

    /**
     * @return string
     */
    private function getInstalledVersion()
    {
        $info = json_decode((string) @file_get_contents($this->pluginPath . 'plugin.json'), true);

        return is_array($info) && isset($info['currentVersion']) ? (string) $info['currentVersion'] : '';
    }
}
