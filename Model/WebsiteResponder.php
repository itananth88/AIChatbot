<?php
namespace Anandan\AIChatbot\Model;

use Anandan\AIChatbot\Helper\Data;

class WebsiteResponder
{
    protected $ollamaClient;
    protected $openaiClient;
    protected $helper;

    public function __construct(OllamaClient $ollamaClient, OpenAIClient $openaiClient, Data $helper)
    {
        $this->ollamaClient = $ollamaClient;
        $this->openaiClient = $openaiClient;
        $this->helper = $helper;
    }

    public function handleWebsiteQuery($query)
    {
        $context = "You are an AI assistant for an eCommerce website. Be polite and helpful.";
        $prompt = "$context Question: $query";
		
		if($this->helper->getSourceClient() == "ollama"){
			$client = $this->ollamaClient->askOllama($prompt);
		}else{
			$client = $this->openaiClient->askOpenAI($prompt);
		}
		return $client;
    }
}
