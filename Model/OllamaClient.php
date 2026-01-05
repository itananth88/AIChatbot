<?php
namespace Anandan\AIChatbot\Model;

use GuzzleHttp\Client;

class OllamaClient
{
    protected $client;
    protected $baseUrl;

    public function __construct()
    {
        $this->client = new Client(['timeout' => 30]);
        $this->baseUrl = 'http://127.0.0.1:11434/api/generate'; // Ollama local API
    }

    public function askOllama($prompt, $model = 'llama3:8b-instruct-q4_K_M')
    {
        try {
            $response = $this->client->post($this->baseUrl, [
                'json' => [
                    'model' => $model,
                    'prompt' => $prompt,
                    'stream' => false
                ]
            ]);
            $data = json_decode($response->getBody(), true);
            return $data['response'] ?? 'Sorry, I could not generate a response.';
        } catch (\Exception $e) {
            return 'Ollama connection error: ' . $e->getMessage();
        }
    }
}
