<?php
/**
 * Chatbot API Endpoint
 * This endpoint uses the existing chatbot logic
 */

function handleChatbotRequest(string $method, ?string $id, array $data): array
{
    if ($method !== 'POST') {
        http_response_code(405);
        return [
            'success' => false,
            'error' => 'Method not allowed. Use POST.'
        ];
    }
    
    $prompt = trim($data['prompt'] ?? '');
    if ($prompt === '') {
        http_response_code(400);
        return [
            'success' => false,
            'error' => 'Missing prompt'
        ];
    }
    
    // Use existing chatbot.php logic
    // We'll create a simplified version here or redirect
    // For now, return a message to use the direct endpoint
    return [
        'success' => false,
        'error' => 'Please use POST /api/chatbot.php directly',
        'message' => 'Chatbot endpoint is available at /api/chatbot.php'
    ];
}

