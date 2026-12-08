<?php

namespace Resplease\Core\Web;

use Plainwork\Http\Router;

class Routes
{
    public function __invoke(Router $r)
    {
        $r->shortcut('', 'admin');
        $r->shortcut('admin', 'admin/event');

    /* top menu */
        $r->meta('admin*', 'mainMenu', ['admin/event', [], '__Events__'], 20);
        $r->meta('admin*', 'mainMenu', ['admin/setting', [], '__Settings__'], 80);

    // INSTALL
        $r->middleware('*', Middleware\CheckInstall::class, 25);
        // $r->any('install', Install\Page\InstallPage::class);
        $r->any('admin/uninstall', Admin\Uninstall\Index::class);

        $r->any('admin/setting', Admin\Setting\Index::class);
        $r->meta('admin/setting', 'breadcrumb', '__Settings__');
        $r->any('admin/setting/general', Admin\Setting\General\Index::class);
        $r->any('admin/setting/about', Admin\Setting\About\Index::class);

    // ADMIN/EVENT
        $r->any('admin/event', Admin\Event\Index::class);
            $r->meta('admin/event', 'breadcrumb', '__Events__');
        $r->any('admin/event/create', Admin\Event\Create\Index::class);
        $r->any('admin/event/{event}', Admin\Event\Id\Index::class);
            $r->queryParamInt('admin/event/{event}', 'event');
            $r->meta('admin/event/{event}', 'breadcrumb', [Admin\Event\Id\Index::class, 'breadcrumbTitle']);
        $r->any('admin/event/{event}/edit', Admin\Event\Id\Edit\Index::class);
        $r->any('admin/event/{event}/delete', Admin\Event\Id\Delete\Index::class);

    // ADMIN/EVENT/RSVP
        $r->any('admin/event/{event}/rsvp/create', Admin\Event\Id\Rsvp\Create\Index::class);
        $r->any('admin/event/{event}/rsvp/{rsvp}', Admin\Event\Id\Rsvp\Id\Index::class);
        $r->any('admin/event/{event}/rsvp/{rsvp}/delete', Admin\Event\Id\Rsvp\Id\Delete\Index::class);

    // ADMIN/SETTING/REST
        $r->any('admin/setting/rest', Admin\Rest\Index::class);
            $r->meta('admin/setting/rest', 'breadcrumb', '__REST__');
        $r->any('admin/setting/rest/conf', Admin\Rest\Conf\Index::class);

    // ADMIN/SETTING/FRONT
        $r->any('admin/setting/front', Admin\Setting\Front\Index::class);

    // FRONT/EVENT
        $r->any('front/event', Front\Event\Index::class);
        ;
    }
}
