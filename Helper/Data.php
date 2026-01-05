<?php
namespace Anandan\AIChatbot\Helper;

use Psr\Log\LoggerInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;

class Data extends \Magento\Framework\App\Helper\AbstractHelper
{
	/**
     * System configuration paths
     */
    const XML_PATH_CHATBOT_ENABLE 	= 'anandan_aichat/general/enabled';
    const XML_PATH_OPENAI_APIKEY  	= 'anandan_aichat/general/api_key';
    const XML_PATH_CLIENT  			= 'anandan_aichat/general/client_source';
	
	protected $logger;
	protected $scopeConfig;
	
	protected $storeManager;
    /**
     * @var EncryptorInterface
     */
    protected $encryptor;
	
    public function __construct(
		\Magento\Framework\App\Helper\Context $context,
		LoggerInterface $logger,
		ScopeConfigInterface $scopeConfig,
		EncryptorInterface $encryptor,
		\Magento\Store\Model\StoreManagerInterface $storeManager
    ) {
		$this->logger = $logger;
		$this->scopeConfig = $scopeConfig;
		$this->encryptor      = $encryptor;
		$this->storeManager = $storeManager;
        parent::__construct($context);
    }
	
	/**
     * Get configuration value
     */
	
    public function getModuleStatus()
	{
		return $this->scopeConfig->getValue(self::XML_PATH_CHATBOT_ENABLE);
	}
	
	
	/**
     * Get configuration value
     */
	
    public function getOpenAiKey()
	{
		return $this->encryptor->decrypt($this->scopeConfig->getValue(self::XML_PATH_OPENAI_APIKEY));
	}
	/**
     * Get configuration value
     */
	
    public function getSourceClient()
	{
		return $this->scopeConfig->getValue(self::XML_PATH_CLIENT);
	}
	/**
     * Get image base url
     */
	
    public function getMediaBaseUrl()
	{
		$mediaUrl = $this->storeManager
			->getStore()
			->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_MEDIA);
	
		return $mediaUrl; 
	}
}
