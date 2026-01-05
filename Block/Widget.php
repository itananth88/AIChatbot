<?php
namespace Anandan\AIChatbot\Block;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Anandan\AIChatbot\Helper\Data;

class Widget extends Template
{
	protected $_helper;

    public function __construct(
		Data $helper,
		Context $context,
        array $data = []
		)
    {
        $this->_helper = $helper;
		parent::__construct($context, $data);
    }


    public function getModuleStatus()
    {
        return $this->_helper->getModuleStatus();
    }

    public function getChatUrl()
    {
        return $this->getUrl('aichatbot/chat/ask');
    }
}
