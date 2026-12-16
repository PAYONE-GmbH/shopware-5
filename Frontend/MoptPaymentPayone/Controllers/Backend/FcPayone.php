<?php

use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Query\Expr\Join;
use Shopware\Components\CSRFWhitelistAware;
use Shopware\Models\Order\Order;
use Shopware\Plugins\Community\Frontend\MoptPaymentPayone\Components\Payone\PayoneRequest;
use Shopware\Plugins\Community\Frontend\MoptPaymentPayone\Components\Payone\PayoneEnums;

require_once 'MoptConfigPayone.php';

/*
 * (c) shopware AG <info@shopware.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/**
 * Class Shopware_Controllers_Backend_FcPayone
 */
class Shopware_Controllers_Backend_FcPayone extends Enlight_Controller_Action implements CSRFWhitelistAware
{
    /**
     * PayoneMain
     * @var Mopt_PayoneMain
     */
    protected $moptPayoneMain = null;

    /**
     * PayoneMain
     * @var Mopt_PayonePaymentHelper
     */
    protected $moptPayonePaymentHelper = null;

    protected $mid = '';
    protected $aid = '';
    protected $pid = '';
    protected $apikey = '';
    protected $testfailed = false;
    protected $aLogcontext = array(" ", " ", " ");
    protected $aMinimumParams = null;
    protected $logging;

    /**
     * Init controller
     */
    /**
     * lower case names of actions that change state,
     * they need the update privilege and a valid CSRF token
     */
    protected $writeActions = [
        'connectiontest',
        'ajaxsavepayoneconfig',
        'ajaxsaveiframeconfig',
        'ajaxsavepaypalconfig',
        'ajaxsaveapplepaycert',
        'ajaxsaveapplepaykey',
    ];

    /**
     * Init controller
     */
    public function init()
    {
        $this->logging = new Logging();
        $this->logging->lfile(Shopware()->Container()->get('kernel')->getLogDir() . '/moptPayoneConnectionTest.log');
    }

    /**
     * ACL and CSRF check for all actions
     */
    public function preDispatch()
    {
        if (!Mopt_PayoneBackendSecurity::isRequestAllowed($this->Request(), $this->writeActions)) {
            $this->forward('forbidden');
            return;
        }
        $this->View()->assign('moptPayoneCsrfToken', Mopt_PayoneBackendSecurity::getCsrfToken());
    }

    /**
     * @param mixed $value
     * @return string
     */
    protected function escapeHtml($value)
    {
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value);
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @param mixed $limit
     * @return int
     */
    protected function sanitizeLimit($limit)
    {
        $limit = (int) $limit;
        if ($limit <= 0) {
            return 10;
        }

        return min($limit, 500);
    }

    /**
     * @return void
     */
    public function forbiddenAction()
    {
        Mopt_PayoneBackendSecurity::sendForbidden($this);
    }

    /**
     * Returns a list of actions which are allowed to be called without a CSRF token.
     *
     * @return array
     */
    public function getWhitelistedCSRFActions()
    {
        // These pages can not send Shopware's X-CSRF-Token. State changing actions are protected
        // by Mopt_PayoneBackendSecurity in preDispatch() instead (own token + ACL).
        $returnArray = array(
            'forbidden',
            'index',
            'connectionconfig',
            'connectiontest',
            'ajaxgetTestResults',
            'generalconfig',
            'generalconfigData',
            'unzer',
            'klarna',
            'googlepay',
            'click2pay',
            'transactionstatusconfig',
            'paymentstatusconfig',
            'paymentstatusconfigData',
            'amazonpay',
            'applepay',
            'ratepay',
            'riskcheck',
            'addresscheck',
            'creditcard',
            'creditcard_iframe',
            'ajaxapilog',
            'apilog',
            'debit',
            'ajaxgetPaymentStatusConfig',
            'ajaxgetRiskCheckConfig',
            'transactionlog',
            'ajaxcreditcard',
            'ajaxgetCreditCardConfig',
            'ajaxgetIframeConfig',
            'ajaxgetPaypalConfig',
            'ajaxfinance',
            'ajaxgetFinanceConfig',
            'ajaxonlinetransfer',
            'ajaxgetOnlineTransferConfig',
            'ajaxwallet',
            'ajaxgetWalletConfig',
            'ajaxtransactionstatus',
            'ajaxtransactionstatusconfig',
            'ajaxgetTransactionStatusConfig',
            'ajaxriskcheck',
            'ajaxtextblocks',
            'ajaxgettextblocks',
            'ajaxsavetextblocks',
            'ajaxSavePaymentConfig',
            'ajaxSavePayoneConfig',
            'ajaxSaveIframeConfig',
            'ajaxSavePaypalConfig',
            'ajaxgetRatepayConfig',
            'ajaxgetAmazonConfig',
            'ajaxsaveApplepayCert',
            'ajaxsaveApplepayKey',
            'paypalexpress',
            'paypalexpressv2',
            'connectiontestData'
        );
        return $returnArray;
    }

    /**
     * Returns the payment plugin config data.
     *
     * @return Shopware_Plugins_Frontend_MoptPaymentPayone_Bootstrap
     */
    public function Plugin()
    {
        return Shopware()->Plugins()->Frontend()->MoptPaymentPayone();
    }

    public function indexAction()
    {
        $params = $this->get('MoptPayoneMain')->getParamBuilder()->buildAuthorize("mopt_payone_creditcard");

        $filename = __DIR__ . '/../../dashboardconfig.txt';

        $config = file_get_contents($filename);
        $aConfig = json_decode($config);
        $datas = array();
        $title = $aConfig->Titel;
        $sql = $aConfig->SQL;
        $i = 0;
        foreach ($sql as $statement) {
            $datas[$i] = Shopware()->Db()->fetchall($statement);
            $i++;
        }
        $i = 0;
        foreach ($datas as $data) {
            $ret[$i]['data'] = $data[0]['platzhalter'];
            $ret[$i]['title'] = $title[$i];
            $i++;
        }

        $this->View()->assign(array(
            "data" => $ret,
            "title" => $title,
            "params" => $params,
        ));
    }

    /**
     * @return void
     * @throws \Doctrine\ORM\Exception\NotSupported
     */
    public function connectionconfigAction()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "data" => $data,
        ));
    }

    /**
     * @return void
     * @throws Enlight_Exception
     */
    public function connectiontestDataAction()
    {
        sleep(2);
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        $filename = Shopware()->Container()->get('kernel')->getLogDir() . '/moptPayoneConnectionTest.log';
        if (!is_file($filename)) {
            return;
        }
        $resultfile = fopen($filename, "r");
        $aLines = '';
        while (!feof($resultfile)) {
            $aLines .= fgets($resultfile) . "<br>";
        }
        fclose($resultfile);
        echo $aLines;
    }

    /**
     * @return void
     * @throws Enlight_Exception
     * @throws \Doctrine\ORM\Exception\NotSupported
     */
    public function connectiontestAction()
    {
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        $this->mid = (string) $this->Request()->getPost('mid');
        $this->aid = (string) $this->Request()->getPost('aid');
        $this->pid = (string) $this->Request()->getPost('pid');
        $this->apikey = (string) $this->Request()->getPost('apikey');

        unlink(Shopware()->Container()->get('kernel')->getLogDir() . '/moptPayoneConnectionTest.log');
        $this->logging->lwrite('<span style="color: green;">Starte Verbindungstest</span>', $this->aLogcontext);
        if (!$this->testfailed) {
            $this->creditcardCheck('V', '4111111111111111', 'cc');
        }
        if (!$this->testfailed) {
            $this->creditcardCheck('M', '5500000000000004', 'cc');
        }
        if (!$this->testfailed) {
            $this->vorkasseCheck();
        }
        if (!$this->testfailed) {
            $this->rechnungCheck();
        }
        if (!$this->testfailed) {
            $this->lastschriftCheck();
        }
    }

    /**
     * @return string
     */
    private function getFutureExpiredate()
    {
        $future = new DateTime();
        $future->modify("+2 years");
        return $future->format("ym");
    }

    /**
     * @param array $params
     * @return array
     */
    private function setTestRequestParams($params)
    {
        $minParams = [
            'firstname' => 'Timo',
            'lastname' => 'Tester',
            'country' => 'DE',
            'amount' => '2099', 'currency' => 'EUR',
            'aid' => $this->aid,
            'mid' => $this->mid,
            'portalid' => $this->pid,
            'key' => $this->apikey,
            'reference' => random_int(10000000, 99999999),
            'ecommercemode' => 'internet',
            'successurl' => 'https://payone.com',
            'mode' => 'test',
        ];
        $params = array_merge($minParams, $params);
        return $params;
    }

    /**
     * @param array $params
     * @param string $paymentFull
     * @return void
     */
    private function doTestrequest($params, $paymentFull)
    {
        $testRequestString = Shopware()->Snippets()->getNamespace('backend/mopt_config_payone/main')
            ->get('testRequest', 'teste Request Preauthorisierung im Modus Test mit Zahlart', false);
        $testSuccessString = Shopware()->Snippets()->getNamespace('backend/mopt_config_payone/main')
            ->get('testSuccess', 'Test erfolgreich', false);
        $testFailedString = Shopware()->Snippets()->getNamespace('backend/mopt_config_payone/main')
            ->get('testFailed', 'Test fehlgeschlagen', false);
        $testErrorString = Shopware()->Snippets()->getNamespace('backend/mopt_config_payone/main')
            ->get('testError', 'Fehlermeldung', false);
        $this->logging->lwrite('<span style="color: yellow;">' . $testRequestString . ' ' . $paymentFull . '</span>');
        $this->moptPayoneMain = $this->Plugin()->Application()->MoptPayoneMain();
        $this->moptPayonePaymentHelper = $this->moptPayoneMain->getPaymentHelper();

        // $params = $this->moptPayoneMain->getParamBuilder()->buildAuthorize(0);
        $request = new PayoneRequest(PayoneRequest::PREAUTH);
        $response = $request->request(PayoneRequest::PREAUTH,$params);

        if ($response->getStatus() == "APPROVED") {
            $this->logging->lwrite('<span style="color: green;">' . $testSuccessString . '</span>');
        } else {
            $this->logging->lwrite('<span style="color: red;">' . $testFailedString . '</span>');
            $this->logging->lwrite('<span style="color: red;">' . $testErrorString . ':' . htmlspecialchars((string) $response->getErrorMessage(), ENT_QUOTES, 'UTF-8') . '</span>');

            $this->testfailed = true;
        }
    }

    /**
     * @param string $cardType
     * @param string $cardPan
     * @param string $clearingType
     * @return void
     */
    public function creditcardCheck($cardType, $cardPan, $clearingType)
    {
        $params = [
            'clearingtype' => $clearingType,
            'cardpan' => $cardPan, 'cardtype' => $cardType,
            'cardexpiredate' => $this->getFutureExpiredate()
        ];

        $cardTypeFull = $cardType === 'V' ? 'Visa' : 'Mastercard';
        $paymentFull = 'mopt_payone_creditcard' . '(' . $cardTypeFull . ')';
        $params = $this->setTestRequestParams($params);
        $this->doTestrequest($params, $paymentFull);
    }

    /**
     * @return void
     */
    public function vorkasseCheck()
    {
        $params = [
            'clearingtype' => 'vor',
        ];
        $paymentFull = 'mopt_payone__acc_payinadvance';
        $params = $this->setTestRequestParams($params);
        $this->doTestrequest($params, $paymentFull);
    }

    /**
     * @return void
     */
    public function rechnungCheck()
    {
        $params = [
            'clearingtype' => 'rec',
        ];

        $paymentFull = 'mopt_payone__acc_invoice';
        $params = $this->setTestRequestParams($params);
        $this->doTestrequest($params, $paymentFull);
    }

    /**
     * @return void
     */
    public function lastschriftCheck()
    {

        $params = [
            'clearingtype' => 'elv',
            'bankaccount' => '2599100003',
            'bankcountry' => 'DE',
        ];
        $paymentFull = 'mopt_payone__acc_debitnote';
        $params = $this->setTestRequestParams($params);
        $this->doTestrequest($params, $paymentFull);
    }

    /**
     * @return void
     */
    public function apilogAction()
    {
        // API Log Entries
        //creates an empty query builder object
        $builder = Shopware()->Models()->createQueryBuilder();

        //add the select and from path for the query
        $builder->select(array('log'))
            ->from('Shopware\CustomModels\MoptPayoneApiLog\MoptPayoneApiLog', 'log');

        $apilogentries = $builder->getQuery()->getArrayResult();
        $apilogentries = $this->addArrayRequestResponse($apilogentries);

        $this->View()->assign(array(
            "data" => $apilogentries,
            "locale" => Shopware()->Container()->get('locale')
        ));
    }

    /**
     * @return void
     */
    public function ajaxapilogAction()
    {
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        $search = $this->Request()->get('search');

        $offset = max(0, (int) $this->Request()->get('offset'));
        $limit = $this->sanitizeLimit($this->Request()->get('limit'));

        // API Log Entries
        $builder = Shopware()->Models()->createQueryBuilder();
        $builder->select(array('log'))
            ->from('Shopware\CustomModels\MoptPayoneApiLog\MoptPayoneApiLog', 'log');

        if (!empty($search)) {
            $builder->where($builder->expr()->orx(
                $builder->expr()->like('log.requestDetails', '?1'),
                $builder->expr()->like('log.responseDetails', '?1'),
                $builder->expr()->like('log.merchantId', '?1'),
                $builder->expr()->like('log.portalId', '?1'),
                $builder->expr()->like('log.request', '?1'),
                $builder->expr()->like('log.response', '?1'),
                $builder->expr()->like('log.responseDetails', '?1'),
                $builder->expr()->like('log.creationDate', '?1')
            ));
            $builder->setParameter('1', '%' . $search . '%');
        }

        $builder->setFirstResult($offset)->setMaxResults($limit);
        $apilogentries = $builder->getQuery()->getArrayResult();
        $total = Shopware()->Models()->getQueryCount($builder->getQuery());
        $apilogentries = $this->addArrayRequestResponse($apilogentries);
        $ret = array('total' => $total, 'rows' => $apilogentries);
        $encoded = json_encode($ret);
        echo $encoded;
    }

    /**
     * @return void
     */
    public function ajaxtransactionstatusAction()
    {
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        $search = $this->Request()->get('search');
        $limit = $this->sanitizeLimit($this->Request()->get('limit'));
        $offset = max(0, (int) $this->Request()->get('offset'));

        $builder = Shopware()->Models()->createQueryBuilder();
        $builder->select('log')
            ->from('Shopware\CustomModels\MoptPayoneTransactionLog\MoptPayoneTransactionLog', 'log');

        $order = (array)$this->Request()->getParam('sort', array());

        $sortableFields = [
            'id', 'transactionId', 'orderNr', 'paymentId', 'status', 'portalId', 'balance',
            'liveMode', 'creationDate', 'transactionDate', 'updateDate', 'sequenceNr', 'claim',
        ];
        $order = array_filter($order, function ($ord) use ($sortableFields) {
            return is_array($ord) && isset($ord['property']) && in_array($ord['property'], $sortableFields, true);
        });

        if ($order) {
            foreach ($order as $ord) {
                $direction = (isset($ord['direction']) && strtoupper($ord['direction']) === 'ASC') ? 'ASC' : 'DESC';
                $builder->addOrderBy('log.' . $ord['property'], $direction);
            }
        } else {
            $builder->addOrderBy('log.creationDate', 'DESC');
        }

        $builder->addOrderBy('log.creationDate', 'DESC');

        if (!empty($search)) {
            $builder->where($builder->expr()->orx(
                $builder->expr()->like('log.creationDate', '?1'),
                $builder->expr()->like('log.transactionId', '?1'),
                $builder->expr()->like('log.portalId', '?1'),
                $builder->expr()->like('log.status', '?1'),
                $builder->expr()->like('log.transactionDate', '?1'),
                $builder->expr()->like('log.updateDate', '?1'),
                $builder->expr()->like('log.balance', '?1'),
                $builder->expr()->like('log.details', '?1'),
                $builder->expr()->like('log.orderNr', '?1'),
                $builder->expr()->like('log.paymentId', '?1'),
                $builder->expr()->like('log.creationDate', '?1')
            ));
            $builder->setParameter('1', '%' . $search . '%');
        }

        $builder->setFirstResult($offset)->setMaxResults($limit);

        $result = $builder->getQuery()->getArrayResult();
        $total = Shopware()->Models()->getQueryCount($builder->getQuery());
        $result = $this->addArrayOrderDetails($result);

        $ret = array('total' => $total, 'rows' => $result);
        $encoded = json_encode($ret);
        echo $encoded;
    }

    /**
     * @return void
     * @throws \Doctrine\ORM\Exception\NotSupported
     */
    public function paymentstatusconfigAction()
    {
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();

        if (version_compare(Shopware()->Config()->version, '5.5', '>=') || Shopware()->Config()->get('version') === '___VERSION___') {
            $orderRepository = Shopware()->Models()->getRepository(Order::class);
            $data = $orderRepository->getPaymentStatusQuery()->getArrayResult();
            $data = array_map([$this, 'getPaymentStatusTranslation'], $data);
        } else {
            $builder = Shopware()->Models()->createQueryBuilder();
            $data = $builder->select('a.id, a.description')
                ->from('Shopware\Models\Order\Status', 'a')
                ->where('a.group = \'payment\'')
                ->getQuery()->getArrayResult();
        }

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "payonepaymentstates" => $data,
            "data" => $data,
        ));
    }

    public function paymentstatusconfigDataAction()
    {
        $data = array();
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();

        $paymentid = $this->Request()->getParam('paymentid');
        $data['data'] = $this->get('MoptPayoneMain')->getPayoneConfig($paymentid, true);
        $data['status'] = 'success';
        $encoded = json_encode($data);
        echo $encoded;
    }

    public function transactionlogAction()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $this->View()->assign(array
        (
            "data" => $data,
            "locale" => Shopware()->Container()->get('locale')
        ));
    }

    public function creditcardAction()
    {
        $shopRepo = Shopware()->Models()->getRepository('Shopware\Models\Shop\Shop');
        $shops = $shopRepo->findAll();
        $this->View()->assign(array(
            "shops" => $shops,
        ));
    }

    public function ajaxgetIframeConfigAction()
    {
        $shopId = $this->Request()->getParam('paymentid');
        $data = array();
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        $repository = Shopware()->Models()->getRepository('Shopware\CustomModels\MoptPayoneCreditcardConfig\MoptPayoneCreditcardConfig');
        if ($shopId) {
            $query = $this->getAllPaymentsQuery(array('shopId' => $shopId), null, $repository);
        } else {
            $query = $this->getAllPaymentsQuery(array('isDefault' => true), null, $repository);
        }
        $configData = $query->getArrayResult();
        if (!$configData) {
            $query = $this->getAllPaymentsQuery(array('isDefault' => true), null, $repository);
            $configData = $query->getArrayResult();
        }
        $data['data'] = $configData[0];
        $data['status'] = 'success';
        $encoded = json_encode($data);
        echo $encoded;
    }

    public function ajaxgetPaypalConfigAction()
    {
        $data = array();
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();

        $repository = Shopware()->Models()->getRepository('Shopware\CustomModels\MoptPayonePaypal\MoptPayonePaypal');
        $query = $this->getAllPaymentsQuery(null, null, $repository);
        $iframedata = $query->getArrayResult();
        $data['iframedata'] = $iframedata;
        $data['status'] = 'success';
        $encoded = json_encode($data);
        echo $encoded;
    }

    public function ajaxgetRatepayConfigAction()
    {
        $data = array();
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();

        $repository = Shopware()->Models()->getRepository('Shopware\CustomModels\MoptPayoneRatepay\MoptPayoneRatepay');
        $query = $this->getAllPaymentsQuery(null, null, $repository);
        $ratepaydata = $query->getArrayResult();
        // replace currencyId field currency->name Field for Display
        foreach ($ratepaydata as $key => $ratepayconfig) {
            $currencies = Shopware()->Models()->getRepository('Shopware\Models\Shop\Currency');
            $currencyId = $ratepayconfig['currencyId'];
            $currency = $currencies->findOneBy(array('id' => $currencyId));
            $ratepaydata[$key]['currency'] = $currency->getName();
        }
        $data['ratepaydata'] = $ratepaydata;
        $data['status'] = 'success';
        $encoded = json_encode($data);
        echo $encoded;
    }

    public function ajaxgetAmazonConfigAction()
    {
        $data = array();
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();

        $repository = Shopware()->Models()->getRepository('Shopware\CustomModels\MoptPayoneAmazonPay\MoptPayoneAmazonPay');
        $query = $this->getAllPaymentsQuery(null, null, $repository);
        $amazondata = $query->getArrayResult();
        $data['amazondata'] = $amazondata;
        $data['status'] = 'success';
        $encoded = json_encode($data);
        echo $encoded;
    }

    public function debitAction()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__%debit%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "data" => $data,
        ));
    }

    public function klarnaAction()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__%klarna%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "data" => $data,
        ));
    }

    public function amazonpayAction()
    {
        // $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        $amazonpayRepo = Shopware()->Models()->getRepository('Shopware\CustomModels\MoptPayoneAmazonPay\MoptPayoneAmazonPay');
        $amazonpayConfigs = $amazonpayRepo->findAll();
        $shopRepo = Shopware()->Models()->getRepository('Shopware\Models\Shop\Shop');
        $shops = $shopRepo->findAll();
        $shopCount = count($shops);
        $configCount = count($amazonpayConfigs);
        $showAddButton = $shopCount > $configCount;

        // fix possible quotes in shopname breaking javascript
        foreach ($shops as $shop) {
            $shop->setName(htmlentities($shop->getName(), ENT_QUOTES, 'UTF-8', false));
        }

        $this->View()->assign(array(
            "amazonpayconfigs" => $amazonpayConfigs,
            "shops" => $shops,
            "showAddButton" => $showAddButton
        ));
    }

    public function transactionstatusconfigAction()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "data" => $data,
        ));
    }

    public function generalconfigAction()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "data" => $data,
        ));
    }

    public function generalconfigDataAction()
    {
        $paymentHelper = new Mopt_PayonePaymentHelper();
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        $paymentid = $this->Request()->getParam('paymentid');
        $paymentName = $paymentHelper->getPaymentNameFromId($paymentid);
        $data['data'] = $this->get('MoptPayoneMain')->getPayoneConfig($paymentid, true);
        $data['paymentName'] = $paymentName;
        $data['status'] = 'success';
        $encoded = json_encode($data);
        echo $encoded;
    }

    public function riskcheckAction()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "data" => $data,
        ));
    }

    public function addresscheckAction()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "data" => $data,
        ));
    }

    public function applepayAction()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__ewallet_apple%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "data" => $data,
        ));
    }

    public function googlepayAction()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__ewallet_googlepay%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "data" => $data,
        ));
    }

    public function click2payAction()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__ewallet_click2pay%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "data" => $data,
        ));
    }

    public function unzerAction()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__fin_payolution%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "data" => $data,
        ));
    }

    public function ajaxSavePayoneConfigAction()
    {
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        $paymentData = $this->Request()->getPost();
        $data['status'] = 'success';
        $data['message'] = 'Zahlungsart erfolgreich gespeichert!';
        $this->createPayoneConfig($paymentData);
        if (isset($paymentData['apiKey'])) {
            $this->createPayoneCreditcardConfig($paymentData);
        }
        $encoded = json_encode($data);
        echo $encoded;
    }

    public function ajaxSaveIframeConfigAction()
    {
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        $paymentData = $this->Request()->getPost();
        $data['status'] = 'success';
        $data['message'] = 'Konfiguration erfolgreich gespeichert!';
        $this->createIframeConfig($paymentData);
        $encoded = json_encode($data);
        echo $encoded;
    }

    public function ajaxSavePaypalConfigAction()
    {
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        $paymentData = $this->Request()->getPost();
        $data['status'] = 'success';
        $data['message'] = 'Konfiguration erfolgreich gespeichert!';

        $paypalRepo = Shopware()->Models()->getRepository(
            'Shopware\CustomModels\MoptPayonePaypal\MoptPayonePaypal'
        );
        $paypalConfigs = $paypalRepo->findAll();

        // Remove all configs that don't exist in the form data
        foreach ($paypalConfigs as $paypalConfig) {
            $configStillExists = false;
            foreach ($paymentData['row'] as $config) {
                if ($paypalConfig->getId() == $config['id']) {
                    $configStillExists = true;
                }
            }
            if ($configStillExists === false) {
                Shopware()->Models()->remove($paypalConfig);
                Shopware()->Models()->flush();
            }
        }
        foreach ($paymentData['row'] as $config) {
            $this->createPaypalConfig($config);
        }
        $encoded = json_encode($data);
        echo $encoded;
    }

    public function ajaxSaveApplepayCertAction()
    {
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        echo $this->saveApplepayUpload('pem');
    }

    public function ajaxSaveApplepayKeyAction()
    {
        $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        echo $this->saveApplepayUpload('key');
    }

    /**
     * Stores an uploaded Apple Pay certificate or key under a server generated name,
     * readable only by the web server user.
     *
     * @param string $extension 'pem' or 'key'
     * @return string|int path of the stored file or 0 on error
     */
    protected function saveApplepayUpload($extension)
    {
        if (!isset($_FILES['file']) || !is_array($_FILES['file'])
            || $_FILES['file']['error'] !== UPLOAD_ERR_OK
            || empty($_FILES['file']['name']) || $_FILES['file']['size'] <= 0
            || $_FILES['file']['size'] > 64 * 1024
        ) {
            return 0;
        }

        $fileType = strtolower(pathinfo((string) $_FILES['file']['name'], PATHINFO_EXTENSION));
        if ($fileType !== $extension) {
            return 0;
        }

        $content = file_get_contents($_FILES['file']['tmp_name']);
        if ($content === false || strpos($content, '-----BEGIN ') === false) {
            return 0;
        }

        $folder = rtrim(Shopware()->Container()->getParameter('kernel.root_dir'), '/') . '/var/cert/';
        if (!is_dir($folder) && !mkdir($folder, 0700, true) && !is_dir($folder)) {
            return 0;
        }

        $location = $folder . 'applepay_' . bin2hex(random_bytes(8)) . '.' . $extension;
        if (!move_uploaded_file($_FILES['file']['tmp_name'], $location)) {
            return 0;
        }
        chmod($location, 0600);

        return $location;
    }

    /**
     * @param array $options
     * @return \Shopware\CustomModels\MoptPayoneCreditcardConfig\MoptPayoneCreditcardConfig
     */
    public function createIframeConfig($options)
    {
        $repository = Shopware()->Models()->getRepository('Shopware\CustomModels\MoptPayoneCreditcardConfig\MoptPayoneCreditcardConfig');
        $payment = $repository->findOneBy(
            array(
                'shopId' => $options['paymentId']
            )
        );
        if (!$payment) {
            $shopRepo = Shopware()->Models()->getRepository('Shopware\Models\Shop\Shop');
            $shop = $shopRepo->findOneBy(
                array(
                    'id' => $options['paymentId']
                )
            );
            $options['shop'] = $shop;
            $options['liveMode'] = $options['liveMode'] == "true"? 1 : 0;
            $payment = new \Shopware\CustomModels\MoptPayoneCreditcardConfig\MoptPayoneCreditcardConfig();
            $payment->setId('');
            $payment->setErrorLocaleId(74);
            unset($options['id']);
            unset($options['paymentId']);
        }

        $options['liveMode'] = $options['liveMode'] == "true" ? 1 : 0;
        $payment->fromArray($options);
        Shopware()->Models()->persist($payment);
        Shopware()->Models()->flush($payment);

        return $payment;
    }

    /**
     * @param array $data
     * @return \Shopware\CustomModels\MoptPayonePaypal\MoptPayonePaypal
     */
    public function createPaypalConfig($data)
    {
        // if new image was uploaded $data['image'] contains the image base64 encoded
        if (!empty($data['filename'])) {
            $url = $this->storePaypalImage(isset($data['image']) ? $data['image'] : '');
            if ($url === false) {
                unset($data['image']);
            } else {
                $data['image'] = $url;
            }
        }
        unset($data['filename']);

        $repository = Shopware()->Models()->getRepository('Shopware\CustomModels\MoptPayonePaypal\MoptPayonePaypal');
        $payment = $repository->findOneBy(
            array(
                'id' => $data['id']
            )
        );
        $shopRepo = Shopware()->Models()->getRepository('Shopware\Models\Shop\Shop');
        $shop = $shopRepo->findOneBy(
            array(
                'id' => $data['shop']
            )
        );
        $data['shop'] = $shop;

        if (!$payment) {
            $payment = new \Shopware\CustomModels\MoptPayonePaypal\MoptPayonePaypal();
            $payment->setPackStationMode('deny');
            $payment->fromArray($data);
            Shopware()->Models()->persist($payment);
        } else {
            $payment->fromArray($data);
        }
        Shopware()->Models()->flush($payment);

        return $payment;
    }

    /**
     * Validates a base64 data URL image and stores it under a server generated file name.
     * The client supplied file name is never used.
     *
     * @param string $dataUrl
     * @return string|false public URL of the stored image
     */
    protected function storePaypalImage($dataUrl)
    {
        $allowedTypes = [
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_GIF => 'gif',
        ];

        $parts = explode(';base64,', (string) $dataUrl, 2);
        if (count($parts) !== 2) {
            return false;
        }
        $imageDecoded = base64_decode($parts[1], true);
        if ($imageDecoded === false || strlen($imageDecoded) === 0 || strlen($imageDecoded) > 2 * 1024 * 1024) {
            return false;
        }
        $imageInfo = @getimagesizefromstring($imageDecoded);
        if ($imageInfo === false || !isset($allowedTypes[$imageInfo[2]])) {
            return false;
        }

        $path = 'media/image/payone_paypal_' . bin2hex(random_bytes(8)) . '.' . $allowedTypes[$imageInfo[2]];
        $mediaService = $this->container->get('shopware_media.media_service');
        $mediaService->write($path, $imageDecoded);

        return $mediaService->getUrl($path);
    }

    /**
     * @param array $options
     * @return \Shopware\CustomModels\MoptPayoneConfig\MoptPayoneConfig
     */
    public function createPayoneConfig($options)
    {
        $repository = Shopware()->Models()->getRepository('Shopware\CustomModels\MoptPayoneConfig\MoptPayoneConfig');
        $data = $repository->findOneBy(
            array(
                'paymentId' => $options['paymentId']
            )
        );
        if ($data === null) {
            $olddata = $repository->findOneBy(
                array(
                    'paymentId' => 0
                )
            );
            $data = clone($olddata);
            $data->setPaymentId($options['paymentId']);
            $data->setId(null);
            Shopware()->Models()->persist($data);
        };

        $data->fromArray($options);
        if ($options['adresscheckActive'] == "false") {
            $data->setAdresscheckActive(0);
        }
        if ($options['adresscheckActive'] == "true") {
            $data->setAdresscheckActive(1);
        }
        if ($options['adresscheckLiveMode'] == "false") {
            $data->setAdresscheckLiveMode(0);
        }
        if ($options['adresscheckLiveMode'] == "true") {
            $data->setAdresscheckLiveMode(1);
        }
        if ($options['consumerscoreActive'] == "false") {
            $data->setConsumerscoreActive(0);
        }
        if ($options['consumerscoreActive'] == "true") {
            $data->setConsumerscoreActive(1);
        }
        if ($options['consumerscoreLiveMode'] == "false") {
            $data->setConsumerscoreLiveMode(0);
        }
        if ($options['consumerscoreLiveMode'] == "true") {
            $data->setConsumerscoreLiveMode(1);
        }
        if ($options['submitBasket'] == "false") {
            $data->setSubmitBasket(0);
        }
        if ($options['submitBasket'] == "true") {
            $data->setSubmitBasket(1);
        }
        if ($options['liveMode'] == "false") {
            $data->setLiveMode(0);
        }
        if ($options['liveMode'] == "true") {
            $data->setLiveMode(1);
        }
        if ($options['checkAccount'] == "false") {
            $data->setCheckAccount(0);
        }
        if ($options['checkAccount'] == "true") {
            $data->setCheckAccount(1);
        }
        if ($options['showAccountnumber'] == "false") {
            $data->setShowAccountnumber(0);
        }
        if ($options['showAccountnumber'] == "true") {
            $data->setShowAccountnumber(1);
        }
        if ($options['showBIC'] == "false") {
            $data->setShowBic(0);
        }
        if ($options['showBIC'] == "true") {
            $data->setShowBic(1);
        }
        if ($options['mandateActive'] == "false") {
            $data->setMandateActive(0);
        }
        if ($options['mandateActive'] == "true") {
            $data->setMandateActive(1);
        }
        if ($options['mandateDownloadEnabled'] == "false") {
            $data->setMandateDownloadEnabled(0);
        }
        if ($options['mandateDownloadEnabled'] == "true") {
            $data->setMandateDownloadEnabled(1);
        }
        if ($options['applepayVisa'] == "false") {
            $data->setApplepayVisa(0);
        }
        if ($options['applepayVisa'] == "true") {
            $data->setApplepayVisa(1);
        }
        if ($options['applepayMastercard'] == "false") {
            $data->setApplepayMastercard(0);
        }
        if ($options['applepayMastercard'] == "true") {
            $data->setApplepayMastercard(1);
        }
        if ($options['applepayGirocard'] == "false") {
            $data->setApplepayGirocard(0);
        }
        if ($options['applepayGirocard'] == "true") {
            $data->setApplepayGirocard(1);
        }
        if ($options['applepayAmex'] == "false") {
            $data->setApplepayAmex(0);
        }
        if ($options['applepayAmex'] == "true") {
            $data->setApplepayAmex(1);
        }
        if ($options['applepayDiscover'] == "false") {
            $data->setApplepayDiscover(0);
        }
        if ($options['applepayDiscover'] == "true") {
            $data->setApplepayDiscover(1);
        }
        if ($options['applepayDebug'] == "false") {
            $data->setApplepayDebug(0);
        }
        if ($options['applepayDebug'] == "true") {
            $data->setApplepayDebug(1);
        }
        if ($options['allowDifferentAddresses'] == "false") {
            $data->setAllowDifferentAddresses(0);
        }
        if ($options['allowDifferentAddresses'] == "true") {
            $data->setAllowDifferentAddresses(1);
        }
        if ($options['paypalExpressUseDefaultShipping'] == "false") {
            $data->setPaypalExpressUseDefaultShipping(0);
        }
        if ($options['paypalExpressUseDefaultShipping'] == "true") {
            $data->setPaypalExpressUseDefaultShipping(1);
        }
        if ($options['paydirektOrderSecured'] == "false") {
            $data->setPaydirektOrderSecured(0);
        }
        if ($options['paydirektOrderSecured'] == "true") {
            $data->setPaydirektOrderSecured(1);
        }
        if ($options['googlepayAllowVisa'] == "true") {
            $data->setGooglepayAllowVisa(1);
        }
        if ($options['googlepayAllowVisa'] == "false") {
            $data->setGooglepayAllowVisa(0);
        }
        if ($options['googlepayAllowMasterCard'] == "true") {
            $data->setGooglepayAllowMasterCard(1);
        }
        if ($options['googlepayAllowMasterCard'] == "false") {
            $data->setGooglepayAllowMasterCard(0);
        }
        if ($options['googlepayAllowPrepaidCards'] == "true") {
            $data->setGooglepayAllowPrepaidCards(1);
        }
        if ($options['googlepayAllowPrepaidCards'] == "false") {
            $data->setGooglepayAllowPrepaidCards(0);
        }
        if ($options['googlepayAllowCreditCards'] == "true") {
            $data->setGooglepayAllowCreditCards(1);
        }
        if ($options['googlepayAllowCreditCards'] == "false") {
            $data->setGooglepayAllowCreditCards(0);
        }
        if ($options['paypalV2ShowButton'] == "true") {
            $data->setPaypalV2ShowButton(1);
        }
        if ($options['paypalV2ShowButton'] == "false") {
            $data->setPaypalV2ShowButton(0);
        }
        if ($options['payolutionB2bmode'] == "true") {
            $data->setPayolutionB2bMode(1);
        }
        if ($options['payolutionB2bmode'] == "false") {
            $data->setPayolutionB2bMode(0);
        }
        if ($options['paypalExpressUseDefaultShipping'] == "true") {
            $data->setPaypalExpressUseDefaultShipping(1);
        }
        if ($options['paypalExpressUseDefaultShipping'] == "false") {
            $data->setPaypalExpressUseDefaultShipping(0);
        }
        if ($options['paypalEcsActive'] == "true") {
            $data->setPaypalEcsActive(1);
        }
        if ($options['paypalEcsActive'] == "false") {
            $data->setPaypalEcsActive(0);
        }
        Shopware()->Models()->flush($data);

        return $data;
    }

    public function createPayoneCreditcardConfig($options)
    {
        $repository = Shopware()->Models()->getRepository('Shopware\CustomModels\MoptPayoneCreditcardConfig\MoptPayoneCreditcardConfig');
        /** @var $creditcardConfig \Shopware\CustomModels\MoptPayoneCreditcardConfig\MoptPayoneCreditcardConfig */
        $creditcardConfig = $repository->findOneBy(
            array(
                'id' => 1
            )
        );
        $creditcardConfig->fromArray($options);

        Shopware()->Models()->flush($creditcardConfig);
    }

    public function getAllIframeConfigQuery($filter, $order, $repository)
    {
        $builder = $repository->createQueryBuilder('p');
        $builder->select(
            array('p')
        );
        if ($filter !== null) {
            $builder->addFilter($filter);
        }
        if ($order !== null) {
            $builder->addOrderBy($order);
        }

        return $builder->getQuery();
    }

    public function getAllPaymentsQuery($filter = null, $order = null, $repository = null)
    {
        $builder = $repository->createQueryBuilder('p');
        $builder->select(
            array('p')
        );
        if ($filter !== null) {
            $builder->addFilter($filter);
        }
        if ($order !== null) {
            $builder->addOrderBy($order);
        }

        return $builder->getQuery();
    }

    protected function addArrayRequestResponse($result)
    {
        if (!empty($result)) {
            foreach ($result as $key => $entry) {
                $request = '';
                $response = '';
                $dataRequest = explode('|', $entry['requestDetails']);

                foreach ($dataRequest as $value) {
                    $tmp = explode('=', $value);
                    if ($tmp[1]) {
                        $request .= $this->escapeHtml($tmp[0]) . "=" . $this->escapeHtml($tmp[1]) . '<BR>';
                    }
                }
                $dataResponse = explode('|', $entry['responseDetails']);
                foreach ($dataResponse as $value) {
                    $tmp = explode('=', $value);
                    if ($tmp[0] == 'rawResponse') {
                        unset($tmp[1]);
                    }
                    if ($tmp[1]) {
                        $response .= $this->escapeHtml($tmp[0]) . "=" . $this->escapeHtml($tmp[1]) . '<BR>';
                    }
                }
                // values are escaped individually because the popover renders the decoded attribute as HTML
                $result[$key]['requestArray'] = $this->escapeHtml($request);
                $result[$key]['responseArray'] = $this->escapeHtml($response);
            }
        }
        return $result;
    }

    protected function addArrayOrderDetails($result)
    {

        if (!empty($result)) {
            foreach ($result as $key => $entry) {
                $request = '';
                $dataResponse = $entry['details'];
                foreach ($dataResponse as $subkey => $value) {
                    if ($value) {
                        $request .= $this->escapeHtml($subkey) . "=" . $this->escapeHtml($value) . '<BR>';
                    }
                }
                // values are escaped individually because the popover renders the decoded attribute as HTML
                $result[$key]['details'] = $this->escapeHtml($request);
            }
        }
        return $result;
    }

    private function getPaymentStatusTranslation($dataArray)
    {
        switch ($dataArray['name']) {
            case 'amazon_failed':
                $dataArray['description'] = 'Amazon Failed';
                break;
            case 'amazon_delayed':
                $dataArray['description'] = 'Amazon Delayed';
                break;
            default:
                $dataArray['description'] = Shopware()->Snippets()
                    ->getNamespace('backend/static/payment_status')
                    ->get($dataArray['name'], false);

        }
        return $dataArray;
    }

    public function paypalexpressAction()
    {
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__ewallet_paypal_express'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();
        $shopRepo = Shopware()->Models()->getRepository('Shopware\Models\Shop\Shop');
        $shops = $shopRepo->findAll();
        $paypalExpressRepo = Shopware()->Models()->getRepository('Shopware\CustomModels\MoptPayonePaypal\MoptPayonePaypal');
        $paypalConfigs = $paypalExpressRepo->findAll();
        foreach ($paypalConfigs as $paypalConfig) {
            $paypalConfig->file = basename($paypalConfig->getImage());
        }

        // fix possible quotes in shopname breaking javascript
        foreach ($shops as $shop) {
            $shop->setName(htmlentities($shop->getName(), ENT_QUOTES, 'UTF-8', false));
        }
        $shopCount = count($shops);
        $configCount = count($paypalConfigs);
        $showAddButton = $shopCount > $configCount;

        $this->View()->assign(array(
            "shops" => $shops,
            "paypalconfigs" => $paypalConfigs,
            "payonepaymentmethods" => $payonepaymentmethods,
            "showAddButton" => $showAddButton
        ));
    }

    public function paypalexpressv2Action()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__ewallet_paypalv2%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "data" => $data,
        ));
    }

    public function ratepayAction()
    {
        $data = $this->get('MoptPayoneMain')->getPayoneConfig(0, true);
        $repository = Shopware()->Models()->getRepository('Shopware\Models\Payment\Payment');
        $query = $this->getAllPaymentsQuery(array('name' => 'mopt_payone__fin_ratepay%'), null, $repository);
        $payonepaymentmethods = $query->getArrayResult();
        $currencyRepo = Shopware()->Models()->getRepository('Shopware\Models\Shop\Currency');
        $currencies = $currencyRepo->findAll();
        $ratePayRepo = Shopware()->Models()->getRepository('Shopware\CustomModels\MoptPayoneRatepay\MoptPayoneRatepay');
        $ratepayConfigs = $ratePayRepo->findAll();

        $this->View()->assign(array(
            "payonepaymentmethods" => $payonepaymentmethods,
            "data" => $data,
            "currencies" => $currencies,
            "ratepayconfigs" => $ratepayConfigs,
        ));
    }
}

/**
 * Logging class:
 */
class Logging
{
    private $log_file, $fp;

    public function lfile($path)
    {
        $this->log_file = $path;
    }

    public function lwrite($message)
    {
        if (!is_resource($this->fp)) {
            $this->lopen();
        }
        $time = date('[d.m.Y H:i:s]');
        fwrite($this->fp, "$time  $message<BR>");
    }

    public function lclose()
    {
        fclose($this->fp);
    }

    private function lopen()
    {
        $log_file_default = '/tmp/logfile.txt';
        $lfile = $this->log_file ? $this->log_file : $log_file_default;
        $this->fp = fopen($lfile, 'a');
    }
}
