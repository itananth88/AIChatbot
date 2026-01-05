<?php

namespace Anandan\AIChatbot\Model\Config\Source;

class Source implements \Magento\Framework\Option\ArrayInterface
{
    /**
     * Options getter
     *
     * @return array
     */
    public function toOptionArray()
    {
        return [
            ['value' => 'openai', 'label' => __('OpenAI')],
            ['value' => 'ollama', 'label' => __('Ollama')]
        ];
    }
}