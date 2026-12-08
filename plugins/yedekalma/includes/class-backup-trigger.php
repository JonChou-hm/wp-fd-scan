<?php
/**
 * Yedekalma — Yedek tetikleme + status polling.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Yedekalma_Backup_Trigger {

    /** @var Yedekalma_Api_Client */
    private $client;

    /** @var string */
    private $site_url;

    public function __construct( Yedekalma_Api_Client $client, $site_url ) {
        $this->client   = $client;
        $this->site_url = $site_url;
    }

    /**
     * Yedek tetikle. $type: full | files | db
     *
     * @return array { ok, job_id?, message }
     */
    public function trigger( $type = 'full', $note = '' ) {
        $r = $this->client->post( '/api/plugin/backup/trigger', [
            'site_url' => $this->site_url,
            'type'     => $type,
            'note'     => $note,
        ] );

        if ( ! $r['ok'] ) {
            $msg = isset( $r['body']['message'] ) ? $r['body']['message'] : __( 'Yedek tetikleme başarısız.', 'yedekalma' );
            return [ 'ok' => false, 'message' => $msg, 'code' => $r['code'] ];
        }

        return [
            'ok'      => true,
            'job_id'  => isset( $r['body']['data']['job_id'] ) ? (int) $r['body']['data']['job_id'] : 0,
            'message' => isset( $r['body']['message'] ) ? $r['body']['message'] : __( 'Yedek başlatıldı.', 'yedekalma' ),
        ];
    }

    /**
     * İlerleme sorgu.
     */
    public function status( $job_id ) {
        $r = $this->client->get( '/api/plugin/backup/' . (int) $job_id . '/status' );
        if ( ! $r['ok'] ) {
            return [ 'ok' => false, 'message' => isset( $r['body']['message'] ) ? $r['body']['message'] : 'Unknown error' ];
        }
        return [ 'ok' => true, 'data' => isset( $r['body']['data'] ) ? $r['body']['data'] : [] ];
    }

    /**
     * Son N yedek listesi.
     */
    public function list_recent( $limit = 10, $opts = [] ) {
        $r = $this->client->get( '/api/plugin/backup/list', [
            'site_url' => $this->site_url,
            'limit'    => (int) $limit,
        ], $opts );
        if ( ! $r['ok'] ) {
            return [];
        }
        return isset( $r['body']['data']['backups'] ) ? $r['body']['data']['backups'] : [];
    }

    /**
     * Domain DURUMU (abonelik/ödeme) — panelle aynı: ödeme bekleniyor / süresi doldu / aktif,
     * yedekleme fiilen çalışıyor mu, son yedek zamanı. /api/plugin/config yanıtındaki 'status'
     * bloğundan gelir. Ulaşılamazsa null (banner gizlenir).
     *
     * @return array|null { state, label, message, backups_active, payment_pending, is_expired,
     *                      subscription_expires_at, days_remaining, last_backup_at, has_backups }
     */
    public function get_status( $opts = [] ) {
        $r = $this->client->get( '/api/plugin/config', [ 'site_url' => $this->site_url ], $opts );
        if ( ! $r['ok'] ) {
            return null;
        }
        return isset( $r['body']['data']['status'] ) && is_array( $r['body']['data']['status'] )
            ? $r['body']['data']['status'] : null;
    }
}
