<?php
namespace Anandan\AIChatbot\Model;

use GuzzleHttp\Client;
use Anandan\AIChatbot\Helper\Data;

class OpenAIClient
{	
    protected $client;
    protected $baseUrl;
    protected $_helper;

    public function __construct(Data $helper)
    {
        $this->_helper = $helper;
        $this->client = new Client(['timeout' => 30]);
        $this->baseUrl = 'https://api.openai.com/v1/chat/completions';
    }

    /**
     * Ask OpenAI for a chat-based response
     */
    public function askOpenAI($prompt, $model = 'gpt-3.5-turbo')
    {
		 $apiKey = $this->_helper->getOpenAiKey();
		 
        if (empty($apiKey)) {
            return '❌ OpenAI API key missing. Please set OPENAI_API_KEY in your environment.';
        }

        try {
            $response = $this->client->post($this->baseUrl, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type'  => 'application/json'
                ],
                'json' => [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => 'You are an AI assistant for an eCommerce store.'],
                        ['role' => 'user', 'content' => $prompt]
                    ],
                    'temperature' => 0.7,
                    'max_tokens'  => 300
                ]
            ]);

            $data = json_decode($response->getBody(), true);
            return $data['choices'][0]['message']['content'] ?? 'No response from OpenAI.';
        } catch (\Exception $e) {
            return 'OpenAI connection error: ' . $e->getMessage();
        }
    }
}
