<?php

declare(strict_types=1);

namespace nova\plugin\notify\channels;

use Exception;
use nova\framework\core\Logger;
use nova\plugin\http\HttpClient;
use nova\plugin\notify\dto\NotifyDataDTO;
use nova\plugin\notify\NotifyChannelInterface;
use nova\plugin\notify\WebhookConfig;
use RuntimeException;

class WebhookChannel implements NotifyChannelInterface
{
    /**
     * @throws Exception
     */
    public function send(NotifyDataDTO $data): void
    {
        $webhookConfig = new WebhookConfig();

        if (empty($webhookConfig->url)) {
            throw new RuntimeException('Webhook URL未设置');
        }

        try {

            // 对接 notify 服务的 ntfy 风格头：X-Title / X-Priority / X-Actions（"文字,链接;文字,链接"）
            $actions = [];
            if (!empty($data->actionLeftUrl) && !empty($data->actionLeftText)) {
                $actions[] = $data->actionLeftText . ',' . $data->actionLeftUrl;
            }
            if (!empty($data->actionRightUrl) && !empty($data->actionRightText)) {
                $actions[] = $data->actionRightText . ',' . $data->actionRightUrl;
            }
            $headers = [
                'X-Title' => rawurlencode($data->title ?: ""),
                'X-Priority' => $data->type === NotifyDataDTO::TYPE_DEFAULT ? 'info' : $data->type,
            ];
            if ($actions !== []) {
                $headers['X-Actions'] = rawurlencode(implode(';', $actions));
            }
            if (!empty($webhookConfig->auth_header)) {
                $headers[] = $webhookConfig->auth_header;
            }

            // 发送请求
            $response = $this->sendRequest($webhookConfig->url, $data->message, $headers);

            if ($response['http_code'] === 0 || $response['http_code'] >= 400) {
                throw new RuntimeException('Webhook请求失败: HTTP ' . $response['http_code'] . ' - ' . $response['body']);
            }

            Logger::info('Webhook通知发送成功', [
                'url' => $webhookConfig->url,
                'title' => $data->title,
                'response_code' => $response['http_code']
            ]);
        } catch (Exception $e) {
            Logger::error('Webhook通知异常', [
                'error' => $e->getMessage(),
                'url' => $webhookConfig->url
            ]);
            throw $e;
        }
    }

    /**
     * 发送HTTP请求
     */
    private function sendRequest(string $url, string $data, array $headers): array
    {
        $http  = HttpClient::init();
        $response = $http->setHeaders($headers)->post($data, "raw")->send($url);

        return [
            'http_code' => $response->getHttpCode(),
            'body' => $response->getBody()
        ];
    }
}
