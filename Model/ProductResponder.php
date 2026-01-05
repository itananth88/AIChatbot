<?php
namespace Anandan\AIChatbot\Model;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;

class ProductResponder
{
    protected $productCollectionFactory;
    protected $ollamaClient;
    protected $openaiClient;
    protected $helper;

    // basic stopwords list — extend as needed
    protected $stopwords = [
        'i','me','my','we','our','you','your','he','she','it','they',
        'the','a','an','is','are','was','were','do','does','did','have','has','had',
        'for','of','in','on','at','with','about','from','to','by','as','and','or','but'
    ];

    public function __construct(
        CollectionFactory $productCollectionFactory,
        \Anandan\AIChatbot\Model\OllamaClient $ollamaClient,
        \Anandan\AIChatbot\Model\OpenAIClient $openaiClient,
        \Anandan\AIChatbot\Helper\Data $helper
    ) {
        $this->productCollectionFactory = $productCollectionFactory;
        $this->ollamaClient = $ollamaClient;
        $this->openaiClient = $openaiClient;
        $this->helper = $helper;
    }
	
	/**
     * Detect whether a query is product-related or general.
     */
    public function isProductQuery($text): bool
    {
        if (empty($text) || !is_string($text)) {
            return false;
        }

        $text = mb_strtolower($text);

        // Common product-intent keywords
        $productKeywords = [
            'buy', 'price', 'cost', 'product', 'available', 'in stock', 'model',
            'details', 'show', 'find', 'purchase', 'compare', 'specs', 'color', 'size'
        ];

        // Common FAQ / general-intent keywords
        $faqKeywords = [
            'return', 'refund', 'shipping', 'delivery', 'warranty',
            'cancel', 'payment', 'support', 'policy', 'store', 'location'
        ];

        // Check for direct product-intent words
        foreach ($productKeywords as $keyword) {
            if (strpos($text, $keyword) !== false) {
                return true;
            }
        }

        // If SKU-like pattern (e.g. ABC123 or MGS-001)
        if (preg_match('/[A-Za-z]{2,}[-]?[0-9]{2,}/', $text)) {
            return true;
        }

        // If user mentions something like "show me", "looking for", etc.
        if (preg_match('/\b(show|looking for|find|need|want)\b/', $text)) {
            return true;
        }

        // If it's purely FAQ type (no product hints)
        foreach ($faqKeywords as $keyword) {
            if (strpos($text, $keyword) !== false) {
                return false;
            }
        }

        // Default heuristic: if query is long and descriptive → likely product
        return str_word_count($text) > 3;
    }
	
    /**
     * Public entry — main handler for product-related queries.
     */
    public function handleProductQuery($query)
    {
        $query = trim((string)$query);
        if ($query === '') {
            return "Please provide more details about the product you're looking for.";
        }

        // 1) Quick exact SKU detection (token level)
		$productsByt = [];
        $tokens = $this->tokenize($query);
        foreach ($tokens as $t) {
            if ($this->isLikelySKU($t)) {
                $product = $this->getProductBySku($t);
                if ($product) {
                    $productsByt[] = $product;
                }
            }
        }
		if(!empty($productsByt)){
			return $this->formatProductAnswer($productsByt, $query);
		}

        // 2) Try to extract quoted phrase (user explicitly quoted product)
        $candidate = $this->extractQuotedPhrase($query);
        if ($candidate) {
            $products = $this->searchProductsByPhrase($candidate);
            if (!empty($products)) {
                return $this->formatProductAnswer($products, $query);
            }
        }

        // 3) Extract candidate name by removing stopwords
        $candidate = $this->extractCandidateFromQuery($tokens);
        if ($candidate) {
            $products = $this->searchProductsByPhrase($candidate);
            if (!empty($products)) {
                return $this->formatProductAnswer($products, $query);
            }
        }

        // 4) Fallback: try full query search (name / description / meta)
        $products = $this->searchProductsByPhrase($query);
        if (!empty($products)) {
            return $this->formatProductAnswer($products, $query);
        }

        // 5) Nothing found — let the LLM answer as FAQ/general
        $prompt = $this->buildPromptForNoProduct($query);
        return $this->askLLM($prompt);
    }
	
	private function buildPromptForNoProduct($query)
	{
    return <<<PROMPT
You are a helpful assistant for an online store.
A customer asked: "{$query}"

If the question is not about a product, answer helpfully about store policies, delivery, returns, or FAQs.
Be concise and user-friendly.
PROMPT;
	}

    /**
     * Tokenize and normalize query.
     */
    protected function tokenize(string $text): array
    {
        // remove punctuation (keep alphanumerics and spaces)
        $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', mb_strtolower($text));
        $parts = preg_split('/\s+/', $clean, -1, PREG_SPLIT_NO_EMPTY);
        return $parts ?: [];
    }

    /**
     * Heuristic: is token like a SKU? (alphanumeric, short, contains digits)
     */
    protected function isLikelySKU(string $token): bool
    {
        // tweak this based on your SKU patterns
        if (strlen($token) < 2 || strlen($token) > 40) return false;
        // has at least one digit and one letter OR matches common SKU patterns
        //return (bool)preg_match('/(?=.*\d)(?=.*[a-zA-Z])/', $token);
		return (bool)preg_match('/^[A-Za-z0-9\-.]+$/', $token);
    }

    /**
     * Try to load product by SKU
     */
    protected function getProductBySku(string $sku)
    {
        try {
            // productRepository would be better; but Collection used here for simplicity
            $collection = $this->productCollectionFactory->create()
                ->addAttributeToSelect(['name','price','sku','short_description'])
                ->addAttributeToFilter('sku', $sku)
                ->setPageSize(1);
            return $collection->getFirstItem()->getId() ? $collection->getFirstItem() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Extract phrase inside quotes: "..." or '...'
     */
    protected function extractQuotedPhrase(string $text): ?string
    {
        if (preg_match('/["\']([^"\']{2,})["\']/', $text, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    /**
     * From tokens, remove stopwords and return joined candidate phrase
     */
    protected function extractCandidateFromQuery(array $tokens): ?string
    {
        $filtered = [];
        foreach ($tokens as $t) {
            if (in_array($t, $this->stopwords)) continue;
            // keep tokens that are not just numbers
            if (preg_match('/^\d+$/', $t)) continue;
            $filtered[] = $t;
        }
        // require at least one token
        if (empty($filtered)) return null;
        // join top N tokens (limit to reduce noise)
        $candidate = implode(' ', array_slice($filtered, 0, 6));
        return $candidate;
    }

    /**
     * Search products by a phrase — optimized and small result set.
     * Uses 'like' search on name, description and meta fields.
     */
    protected function searchProductsByPhrase(string $phrase): array
    {
        $phrase = trim($phrase);
        if ($phrase === '') return [];

        // Basic safety: escape percent and underscore
      
		$phrase = $this->extractProductKeywords($phrase);
		$likePhrase = '%' . str_replace(['\\','%','_'], ['\\\\','\\%','\\_'], $phrase) . '%';
		 
		$arrayOfKeys = $this->extractKeywordsCondition($likePhrase);
		
        $collection = $this->productCollectionFactory->create()
            ->addAttributeToSelect(['name','price','sku','short_description','image', 'small_image', 'thumbnail'])
            ->addAttributeToFilter('status', 1) // only enabled
            ->addAttributeToFilter($arrayOfKeys)
            ->setPageSize(10);
		//var_dump($collection->getSelect()->__toString());exit;
		//var_dump(count($collection));exit;
        $items = [];
        foreach ($collection as $p) {
            if (!$p->getId()) continue;
            $items[] = $p;
        }
		
        return $items;
    }
	
	
	private function extractKeywordsCondition($query)
	{
		// Step 1: Normalize and split into individual words
		$words = preg_split('/[\s,]+/', strtolower(trim($query)));
		$words = array_filter($words); // remove empty

		$result = [];

		// Step 2: Generate two-word combinations
		for ($i = 0; $i < count($words); $i++) {
			// single word
			$result[] = ucfirst($words[$i]);
			
			// combine with next word (bi-grams)
			if (isset($words[$i + 1])) {
				$result[] = ucfirst($words[$i]) . ' ' . ucfirst($words[$i + 1]);
			}
		}

		// Step 3: Remove duplicates and re-index
		$results = array_values(array_unique($result));
		$orConditions = [];
		
		$orConditions[] = ['attribute' => 'name', 'like' => $query];
        $orConditions[] = ['attribute' => 'sku', 'like' => $query];
        $orConditions[] = ['attribute' => 'description', 'like' => $query];
        $orConditions[] = ['attribute' => 'short_description', 'like' => $query];
        //$orConditions[] = ['attribute' => 'meta_title', 'like' => $query];
        //$orConditions[] = ['attribute' => 'meta_keyword', 'like' => $query];
				
		foreach($results as $keyword){
			$keyword = str_replace("%", "", $keyword);
			$orConditions[] = ['attribute' => 'name', 'like' => '%'.$keyword.'%'];
		}
		
		return $orConditions;
	}

	
	private function extractProductKeywords($query)
	{
		// Normalize text
		$text = strtolower(trim($query));

		// Remove common non-product filler words
		$stopWords = [
			'show', 'find', 'get', 'buy', 'best', 'one', 'me', 'for', 'a', 'an', 
			'the', 'cheap', 'good', 'top', 'list', 'tell', 'about', 'give', 'need'
		];

		// Tokenize the query (split by space)
		$words = preg_split('/\s+/', $text);

		// Filter out stop words
		$filtered = array_filter($words, function($word) use ($stopWords) {
			return !in_array(trim(strtolower($word)), $stopWords);
		});

		// Combine remaining tokens back into a potential product name
		$cleanQuery = implode(' ', $filtered);

		// Remove unwanted symbols (keep letters, numbers, dash, dot, space)
		$cleanQuery = preg_replace('/[^A-Za-z0-9\-. ]/', '', $cleanQuery);

		// Collapse multiple spaces
		$cleanQuery = preg_replace('/\s+/', ' ', $cleanQuery);

		return trim($cleanQuery);
	}


    /**
     * Build a compact user-facing answer using the product(s) found.
     * If multiple products, list top 3 and let LLM refine with context.
     */
    protected function formatProductAnswer(array $products, string $query)
    {
        // if no products, return empty
        if (empty($products)) {
            return "I couldn't find matching products. Could you provide more details (brand, SKU, color)?";
        }

        // If only one product, give direct product info
        if (count($products) === 1) {
            $p = $products[0];
            $name = $p->getName();
            $sku = $p->getSku();
            $price = number_format($p->getFinalPrice() ?? $p->getPrice(), 2);
            $short = trim(strip_tags($p->getShortDescription() ?: $p->getDescription() ?: ''));
            $url = $p->getProductUrl();
            return "Found: {$name} (SKU: {$sku}) — ₹{$price}. " . ($short ? ($short . ' ') : '') . "View: {$url}";
        }

        // multiple products: give short list then call LLM to craft best answer
        $listText = "";
        $listHtml = "";
        $count = 0;
        foreach ($products as $product) {
            $count++;
            $listText .= "{$count}. {$product->getName()} (SKU: {$product->getSku()}, ₹" . number_format($product->getFinalPrice() ?? $product->getPrice(), 2) . ")\n";
            
			$url 	= $product->getProductUrl();
			$name 	= $product->getName();
			$price 	= number_format($product->getFinalPrice() ?? $product->getPrice(), 2);
			$image 	= $product->getThumbnail();
			
			$mediaUrl = $this->helper->getMediaBaseUrl();
			
			$imageUrl = $mediaUrl . 'catalog/product' . $image;
			$listHtml .= '<a target="_blank" href="'.$url.'" >';
			if($count == 5){
				$listHtml .= '<article class="card" role="listitem" aria-labelledby="p3" style="display: inline-block;padding: 5px;">';
			}else{
				$listHtml .= '<article class="card" role="listitem" aria-labelledby="p3" style="display: inline-block;padding: 5px;margin-bottom: 2px;border-bottom: 3px solid #fff;">';
			}
				$listHtml .= '<a style="width: 25%;float:left;" target="_blank" href="'.$url.'" >
						<img style="height: 100px;" class="thumb" src="'.$imageUrl.'" />
						</a>
						<div style="width: 75%;float:left;padding-left:5px;" class="body">
						  <div class="info">
							<span id="p3" class="title">'.$name.'</span>
							<div class="price-row">
							  <div>
								<span class="price">'.$price.'</span>
							  </div>
							</div>
						  </div>
						</div>
					  </article>
					  </a>';
					  
			if ($count >= 5) break;
        }
		
		return $listHtml;

        $prompt = <<<PROMPT
You are an e-commerce assistant. A customer asked: "{$query}"

Here are some relevant products we found:
{$listText}

Please produce a short recommendation (1-3 sentences) comparing these products and suggesting the best fit.
PROMPT;

        return $this->askLLM($prompt);
    }

    /**
     * Ask configured LLM (Ollama or OpenAI) for an answer.
     */
    protected function askLLM(string $prompt)
    {
        try {
            if ($this->helper->getSourceClient() === 'ollama') {
                return $this->ollamaClient->askOllama($prompt);
            } else {
                return $this->openaiClient->askOpenAI($prompt);
            }
        } catch (\Throwable $e) {
            // fallback message
            return "Sorry — I couldn't reach the assistant right now.";
        }
    }
}
