<?php
namespace Anandan\AIChatbot\Controller\Chat;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;
use Anandan\AIChatbot\Model\ProductResponder;
use Anandan\AIChatbot\Model\WebsiteResponder;
use Anandan\AIChatbot\Helper\Data;

class Ask extends Action
{
    protected $resultJsonFactory;
    protected $productResponder;
    protected $websiteResponder;
    protected $_dataHelper;

    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        ProductResponder $productResponder,
        WebsiteResponder $websiteResponder,
        Data $helper
    ) {
        parent::__construct($context);
        $this->resultJsonFactory = $resultJsonFactory;
        $this->productResponder = $productResponder;
        $this->websiteResponder = $websiteResponder;
        $this->_dataHelper = $helper;
    }

    public function execute()
    {
		if(!$this->_dataHelper->getModuleStatus()){
			return false;
		}
        $question = $this->getRequest()->getParam('q');
        $type = '';
        $response = '';
	
        // Detect type of question
        if ($this->productResponder->isProductQuery($question)) {
			$type = 'product';
            $response = $this->productResponder->handleProductQuery($question);
        } else {
            $response = $this->websiteResponder->handleWebsiteQuery($question);
        }

        return $this->resultJsonFactory->create()->setData([
            'question' => $question,
            'response' => $response,
            'type' => $type
        ]);
    }
}
