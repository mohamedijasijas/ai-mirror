<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
class MirrorLocale
{
    public function handle(Request $request, Closure $next)
    {
        $previous = app()->getLocale();
        $locale = $request->getPreferredLanguage(['en','ta','si']) ?: 'en';
        app()->setLocale($locale);
        try {
            try { $response = $next($request); }
            catch (\Throwable $error) {
                // Render through Laravel so status codes and validation payloads remain intact.
                app(ExceptionHandler::class)->report($error);
                $response = app(ExceptionHandler::class)->render($request,$error);
            }
            if ($response instanceof JsonResponse) {
                $data = $response->getData(true);
                if (is_array($data)) {
                    if (isset($data['message']) && is_string($data['message'])) $data['message'] = __($data['message']);
                    if (isset($data['errors']) && is_array($data['errors'])) {
                        foreach ($data['errors'] as &$messages) {
                            if (is_array($messages)) $messages = array_map(fn($text)=>is_string($text)?__($text):$text,$messages);
                            elseif (is_string($messages)) $messages=__($messages);
                        }
                        unset($messages);
                    }
                    if ($locale !== 'en' && $response->getStatusCode() === 422 && isset($data['errors'])) $data['message'] = __('Please review the highlighted fields.');
                    if ($locale !== 'en' && $response->getStatusCode() === 404) $data['message'] = __('Not Found');
                    $response->setData($data);
                }
            }
            $response->headers->set('Content-Language',$locale);
            $response->setVary('Accept-Language',false);
            $response->headers->set('Cache-Control','no-store, private');
            return $response;
        } finally { app()->setLocale($previous); }
    }
}
