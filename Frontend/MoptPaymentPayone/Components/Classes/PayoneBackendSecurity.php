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
        $session = Shopware()->BackendSession();
        $token = $session->offsetGet(self::SESSION_KEY);
        if (!is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(32));
            $session->offsetSet(self::SESSION_KEY, $token);
        }

        return $token;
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

        $expectedToken = Shopware()->BackendSession()->offsetGet(self::SESSION_KEY);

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
            if (method_exists($role, 'getAdmin') && $role->getAdmin()) {
                return true;
            }

            /** @var Shopware_Components_Acl $acl */
            $acl = $container->get('acl');
            if (!$acl->has(self::ACL_RESOURCE)) {
                return false;
            }

            return (bool) $acl->isAllowed($role, self::ACL_RESOURCE, $privilege);
        } catch (\Exception $e) {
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
        } catch (\Exception $e) {
            // without the resource only admins get access, see isAllowed()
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
        } catch (\Exception $e) {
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
        $response->setHeader('Content-Type', 'application/json', true);
        $response->setBody(json_encode(['status' => 'error', 'success' => false, 'message' => 'Forbidden']));
    }
}
