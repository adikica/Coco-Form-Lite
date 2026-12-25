<?php
// The five AI services, with answers in the forms their documentation shows (no request leaves).
include __DIR__ . '/lib.inc';
use CocoFormLite\AiClient;
$GLOBALS['next'] = null; $GLOBALS['sent'] = array();
add_filter( 'pre_http_request', function ( $null, $args, $url ) { $GLOBALS['sent'] = array( $url, $args ); return $GLOBALS['next']; }, 10, 3 );
$http = fn( int $code, $body, array $headers = array() ): array => array( 'response' => array( 'code' => $code, 'message' => '' ), 'headers' => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( $headers ), 'body' => is_string( $body ) ? $body : wp_json_encode( $body ), 'cookies' => array(), 'filename' => null );
$schema = array( 'type' => 'object', 'properties' => array( 'verdict' => array( 'type' => 'string' ) ), 'required' => array( 'verdict' ), 'additionalProperties' => false );
$key = 'sk-test-ABCDEF1234567890';
$ask = function ( string $p, $answer ) use ( $schema, $key ) { $GLOBALS['next'] = $answer; return AiClient::ask( $p, $key, '', 'SYSTEM', 'USER «ë»', $schema ); };
$good = '{"verdict":"spam"}';
$say = array(
	'anthropic' => fn( $t, $end = 'end_turn' ) => array( 'type' => 'message', 'content' => array( array( 'type' => 'thinking', 'thinking' => '', 'signature' => 'x' ), array( 'type' => 'text', 'text' => $t ) ), 'stop_reason' => $end ),
	'openai'    => fn( $t, $end = 'completed' ) => array( 'status' => $end, 'output' => array( array( 'type' => 'reasoning', 'summary' => array() ), array( 'type' => 'message', 'content' => array( array( 'type' => 'output_text', 'text' => $t ) ) ) ) ),
	'deepseek'  => fn( $t, $end = 'completed' ) => array( 'status' => $end, 'output' => array( array( 'type' => 'message', 'content' => array( array( 'type' => 'output_text', 'text' => $t ) ) ) ) ),
	'google'    => fn( $t, $end = 'STOP' ) => array( 'candidates' => array( array( 'content' => array( 'parts' => array( array( 'text' => 'hm', 'thought' => true ), array( 'text' => $t ) ) ), 'finishReason' => $end ) ) ),
	'mistral'   => fn( $t, $end = 'stop' ) => array( 'choices' => array( array( 'message' => array( 'role' => 'assistant', 'content' => $t ), 'finish_reason' => $end ) ) ),
);
$cut = array( 'anthropic' => 'max_tokens', 'openai' => 'incomplete', 'deepseek' => 'incomplete', 'google' => 'MAX_TOKENS', 'mistral' => 'length' );
$host = array( 'anthropic' => 'https://api.anthropic.com/v1/messages', 'openai' => 'https://api.openai.com/v1/responses', 'deepseek' => 'https://api.deepseek.com/responses', 'google' => 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent', 'mistral' => 'https://api.mistral.ai/v1/chat/completions' );

echo "-- a good answer, a cut one, broken ones\n";
foreach ( array_keys( AiClient::PROVIDERS ) as $p ) {
	$r = $ask( $p, $http( 200, $say[ $p ]( $good ) ) ); [ $url, $args ] = $GLOBALS['sent']; $body = json_decode( $args['body'], true );
	check( "$p: read past the thinking", $r['ok'] && $r['data'] === array( 'verdict' => 'spam' ), json_encode( $r ) );
	check( "$p: right address, short, no redirect, thinking off, no temperature", $url === $host[ $p ] && $args['timeout'] === 5 && $args['redirection'] === 0 && str_contains( strtolower( $args['body'] ), array( 'anthropic' => '"thinking":{"type":"disabled"}', 'google' => 'minimal', 'mistral' => '"reasoning_effort":"none"' )[ $p ] ?? '"effort":"none"' ) && ! str_contains( $args['body'], 'temperature' ) && str_contains( $args['body'], 'SYSTEM' ), $url . $args['body'] );
	check( "$p: the key is in the header only", ! str_contains( $url . $args['body'], $key ) && str_contains( implode( ' ', $args['headers'] ), $key ) );
	$bad = array();
	foreach ( array( 'cut off' => $say[ $p ]( '{"verdict":"sp', $cut[ $p ] ), 'cut off but whole' => $say[ $p ]( $good, $cut[ $p ] ), 'empty text' => $say[ $p ]( '' ), 'prose' => $say[ $p ]( 'This is spam.' ), 'a list' => $say[ $p ]( '["spam"]' ), 'a number' => $say[ $p ]( '7' ), 'missing part' => $say[ $p ]( '{"other":1}' ), 'text is a number' => $say[ $p ]( 5 ), 'text is a list' => $say[ $p ]( array( 'x' ) ), 'HTML page' => '<html><body>Welcome</body></html>', 'nothing' => '', 'null' => 'null', 'a string' => '"spam"', 'a list outside' => '[1,2]', 'numbers all over' => '{"content":7,"output":7,"candidates":7,"choices":7,"stop_reason":"end_turn"}', 'numbers inside' => '{"content":[7],"output":[7],"candidates":[7],"choices":[7],"stop_reason":"end_turn"}', 'deeper' => '{"content":[{"type":"text","text":{}}],"output":[{"type":"message","content":3}],"candidates":[{"content":{"parts":4}}],"choices":[{"message":3}],"stop_reason":"end_turn"}', 'broken bytes' => "\xff\xfe{\"a\":1}" ) as $what => $answer ) {
		try { $r = $ask( $p, $http( 200, $answer ) ); if ( $r['ok'] || $r['error'] !== 'unusable' ) { $bad[] = "$what: " . $r['error']; } } catch ( Throwable $t ) { $bad[] = "$what: " . get_class( $t ) . ' ' . $t->getMessage(); }
	}
	check( "$p: 18 unusable answers are «unusable», no error thrown", $bad === array(), implode( ' | ', $bad ) );
}

echo "-- errors by what they mean\n";
$cases = array(
	array( 'anthropic', 401, '{"type":"error","error":{"type":"authentication_error","message":"invalid x-api-key"}}', 'refused' ),
	array( 'anthropic', 402, '{"type":"error","error":{"type":"billing_error","message":"x"}}', 'refused' ),
	array( 'anthropic', 400, '{"type":"error","error":{"type":"invalid_request_error","message":"Your credit balance is too low to access the Anthropic API. Please go to Plans & Billing"}}', 'refused' ),
	array( 'anthropic', 400, '{"type":"error","error":{"type":"invalid_request_error","message":"You have reached your specified API usage limits."}}', 'refused' ),
	array( 'anthropic', 429, '{"type":"error","error":{"type":"rate_limit_error","message":"x","details":{"error_code":"enforced_spend_limit_reached"}}}', 'refused' ),
	array( 'anthropic', 429, '{"type":"error","error":{"type":"rate_limit_error","message":"slow down"}}', 'busy' ),
	array( 'anthropic', 400, '{"type":"error","error":{"type":"invalid_request_error","message":"prompt is too long"}}', 'rejected' ),
	array( 'anthropic', 404, '{"type":"error","error":{"type":"not_found_error","message":"model"}}', 'rejected' ),
	array( 'anthropic', 529, '{"type":"error","error":{"type":"overloaded_error","message":"Overloaded"}}', 'busy' ),
	array( 'openai', 429, '{"error":{"message":"x","type":"insufficient_quota","code":"credit_balance_exhausted"}}', 'refused' ),
	array( 'openai', 429, '{"error":{"message":"x","type":"x","code":"project_spend_limit_exceeded"}}', 'refused' ),
	array( 'openai', 429, '{"error":{"message":"x","type":"rate_limit_error","code":"rate_limit_exceeded"}}', 'busy' ),
	array( 'openai', 404, '{"error":{"message":"x","code":"model_not_found"}}', 'rejected' ),
	array( 'google', 400, '{"error":{"code":400,"message":"API key not valid. Please pass a valid API key.","status":"INVALID_ARGUMENT","details":[{"reason":"API_KEY_INVALID"}]}}', 'refused' ),
	array( 'google', 402, '{"error":{"code":402,"status":"RESOURCE_EXHAUSTED","message":"Your Prepay credit balance is depleted."}}', 'refused' ),
	array( 'google', 429, '{"error":{"code":429,"status":"RESOURCE_EXHAUSTED","message":"x"}}', 'busy' ),
	array( 'google', 400, '{"error":{"code":400,"status":"INVALID_ARGUMENT","message":"bad schema"}}', 'rejected' ),
	array( 'mistral', 401, '{"detail":"Invalid API Key"}', 'refused' ), array( 'mistral', 402, '{"code":"2308","message":"Out of credits."}', 'refused' ),
	array( 'mistral', 429, '{"code":"1300","message":"Rate limit exceeded"}', 'busy' ), array( 'mistral', 400, '{"code":"1500","message":"Invalid model"}', 'rejected' ),
	array( 'deepseek', 402, '{"error":{"message":"Insufficient Balance"}}', 'refused' ), array( 'deepseek', 503, 'busy', 'busy' ), array( 'deepseek', 302, '', 'busy' ),
	array( 'deepseek', 400, '[]', 'rejected' ), array( 'deepseek', 500, "\xff", 'busy' ),
);
$bad = array(); foreach ( $cases as [ $p, $code, $answer, $want ] ) { try { $r = $ask( $p, $http( $code, $answer ) ); if ( $r['error'] !== $want || $r['ok'] ) { $bad[] = "$p $code «{$r['message']}» → {$r['error']}, not $want"; } } catch ( Throwable $t ) { $bad[] = "$p $code " . $t->getMessage(); } }
check( count( $cases ) . ' documented errors', $bad === array(), implode( ' | ', $bad ) );
$r = $ask( 'mistral', $http( 429, '{"code":"1300","message":"Rate limit exceeded"}', array( 'x-ratelimit-limit-req-minute' => '0' ) ) ); check( 'Mistral with a limit of 0 does not clear by waiting', $r['error'] === 'refused', $r['error'] );
$r = $ask( 'openai', new WP_Error( 'http_request_failed', "cURL error 28: Operation timed out for $key" ) ); check( 'a timeout is «busy», the key is not repeated', $r['error'] === 'busy' && ! str_contains( $r['message'], 'ABCDEF' ), $r['message'] );
$r = $ask( 'openai', $http( 401, array( 'error' => array( 'message' => 'Incorrect API key provided: sk-test-****7890. <script>x</script> You can find it' ) ) ) ); check( 'the service\'s words are shown without key and tags', str_contains( $r['message'], 'Incorrect API key' ) && ! str_contains( $r['message'], '7890' ) && ! str_contains( $r['message'], '<' ), $r['message'] );
check( 'no key or an unknown service: nothing is sent', ( function () use ( $schema ) { $GLOBALS['sent'] = array(); return AiClient::ask( 'openai', '', '', 's', 'u', $schema )['error'] === 'refused' && AiClient::ask( 'evil', 'k', '', 's', 'u', $schema )['error'] === 'refused' && $GLOBALS['sent'] === array(); } )() );
$GLOBALS['next'] = $http( 200, $say['openai']( $good ) ); check( 'a text with broken bytes is still asked about', AiClient::ask( 'openai', $key, '', 's', "ok \xff\xfe", $schema )['ok'] && json_decode( $GLOBALS['sent'][1]['body'] ) !== null );
done();
