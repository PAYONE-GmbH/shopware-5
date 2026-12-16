<?php

/**
 * Access control and CSRF protection for the PAYONE backend pages.
 *
 * The PAYONE backend pages are plain HTML/jQuery pages (no ExtJS), so they can not send
 * Shopware's own X-CSRF-Token. Their actions therefore stay on Shopware's CSRF whitelist,
 * and this class enforces an own per-session token plus an ACL check instead.
 */
class Mopt_PayoneBackendSecurity
{
    const SESSION_KEY = 'moptPayoneBackendCsrfToken';
    const HEADER_NAME = 'X-Mopt-Payone-Csrf-Token';
    const POST_FIELD = '__mopt_payone_csrf_token';
    const ACL_RESOURCE = 'moptpayone';
    const PRIVILEGE_READ = 'read';
    const PRIVILEGE_UPDATE = 'update';

    /**
     * Returns the CSRF token of the current backend session, creates it if needed.
     *
     * @return string
     */
    public static function getCsrfToken()
    {
        $session = self::getSession();
        if ($session === null) {
            return '';
        }
        $token = $session->offsetGet(self::SESSION_KEY);
        if (!is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(32));
            $session->offsetSet(self::SESSION_KEY, $token);
        }

        return $token;
    }

    /**
     * Backend session, works for Shopware versions with and without separate backend session.
     *
     * @return Enlight_Components_Session_Namespace|null
     */
    protected static function getSession()
    {
        try {
            $container = Shopware()->Container();
            foreach (['backendsession', 'BackendSession', 'session'] as $serviceId) {
                if ($container->has($serviceId)) {
                    return $container->get($serviceId);
                }
            }
        } catch (\Throwable $e) {
        }

        return null;
    }

    /**
     * A state changing request must be a POST request carrying the session token.
     *
     * @param Enlight_Controller_Request_Request $request
     * @return bool
     */
    public static function isValidCsrfRequest($request)
    {
        if (!$request->isPost()) {
            return false;
        }

        $sentToken = $request->getHeader(self::HEADER_NAME);
        if (empty($sentToken)) {
            $sentToken = $request->getPost(self::POST_FIELD);
        }

        $session = self::getSession();
        $expectedToken = $session !== null ? $session->offsetGet(self::SESSION_KEY) : null;

        return is_string($sentToken)
            && is_string($expectedToken)
            && $expectedToken !== ''
            && hash_equals($expectedToken, $sentToken);
    }

    /**
     * Checks the ACL privilege of the logged in backend user.
     * If the ACL resource does not exist (plugin not yet updated), only admins are allowed.
     *
     * @param string $privilege
     * @return bool
     */
    public static function isAllowed($privilege)
    {
        try {
            $container = Shopware()->Container();
            if (!$container->has('auth')) {
                return false;
            }
            $identity = $container->get('auth')->getIdentity();
            if (empty($identity) || empty($identity->role)) {
                return false;
            }
            $role = $identity->role;
            if (is_object($role) && method_exists($role, 'getAdmin') && $role->getAdmin()) {
                return true;
            }

            /** @var Shopware_Components_Acl $acl */
            $acl = $container->get('acl');

            // own resource of the plugin
            if ($acl->has(self::ACL_RESOURCE) && $acl->isAllowed($role, self::ACL_RESOURCE, $privilege)) {
                return true;
            }

            // users that may manage payment methods in Shopware may also manage the PAYONE configuration
            return $acl->has('payment') && (bool) $acl->isAllowed($role, 'payment', $privilege);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Creates the ACL resource used by the PAYONE backend controllers.
     *
     * @param int|null $pluginId
     * @return void
     */
    public static function createAclResource($pluginId = null)
    {
        try {
            /** @var Shopware_Components_Acl $acl */
            $acl = Shopware()->Container()->get('acl');
            if (!$acl->hasResourceInDatabase(self::ACL_RESOURCE)) {
                $acl->createResource(
                    self::ACL_RESOURCE,
                    [self::PRIVILEGE_READ, self::PRIVILEGE_UPDATE],
                    'PAYONE',
                    $pluginId
                );
            }
        } catch (\Throwable $e) {
            // without the resource the core "payment" privilege is used, see isAllowed()
        }
    }

    /**
     * Removes the ACL resource.
     *
     * @return void
     */
    public static function deleteAclResource()
    {
        try {
            Shopware()->Container()->get('acl')->deleteResource(self::ACL_RESOURCE);
        } catch (\Throwable $e) {
        }
    }

    /**
     * Checks ACL and, for state changing actions, the CSRF token.
     * The controller has to forward to its forbiddenAction if this returns false.
     *
     * @param Enlight_Controller_Request_Request $request
     * @param string[] $writeActions lower case action names that change state
     * @return bool
     */
    public static function isRequestAllowed($request, array $writeActions)
    {
        $action = strtolower((string) $request->getActionName());
        if ($action === 'forbidden') {
            return true;
        }
        $isWriteAction = in_array($action, $writeActions, true);
        $privilege = $isWriteAction ? self::PRIVILEGE_UPDATE : self::PRIVILEGE_READ;

        if (!self::isAllowed($privilege)) {
            return false;
        }

        return !$isWriteAction || self::isValidCsrfRequest($request);
    }

    /**
     * Writes the 403 response, used by the controllers' forbiddenAction.
     *
     * @param Enlight_Controller_Action $controller
     * @return void
     */
    public static function sendForbidden($controller)
    {
        $controller->Front()->Plugins()->ViewRenderer()->setNoRender();
        $response = $controller->Response();
        $response->setHttpResponseCode(403);
        if ($controller->Request()->isXmlHttpRequest()) {
            $response->setHeader('Content-Type', 'application/json', true);
            $response->setBody(json_encode(['status' => 'error', 'success' => false, 'message' => 'Forbidden']));
            return;
        }
        $response->setHeader('Content-Type', 'text/html; charset=utf-8', true);
        $response->setBody('<p style="font-family:sans-serif;padding:20px">'
            . 'Keine Berechtigung f&uuml;r das PAYONE Kontrollzentrum. Ben&ouml;tigt wird das Recht '
            . '&quot;moptpayone&quot; oder &quot;payment&quot; in der Benutzerrolle.</p>');
    }
}
