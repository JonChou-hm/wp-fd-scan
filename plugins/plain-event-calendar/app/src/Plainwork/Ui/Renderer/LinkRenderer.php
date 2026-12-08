<?php

namespace Plainwork\Ui\Renderer;

use Plainwork\Http\Request;
use Plainwork\Http\RequestFactory;
use Plainwork\Http\Href;
use Plainwork\Ui\Component\Link;
use Plainwork\Ui\Component\HtmlElement;
use Plainwork\Ui\Component\InlineList;
use Plainwork\Core\App;
use Plainwork\Ui\Ui;
use Plainwork\Ui\Html;

final class LinkRenderer
{
    public $app = App::class;
    public $ui = Ui::class;
    public $href = Href::class;
    public $requestFactory = RequestFactory::class;

    public function __invoke(Link $el, Request $request): string
    {
        $isHidden = $this->ui->isPrintView();

        $ret = [];

        $isPrintView = $this->ui->isPrintView();
        $isMenu = $el->isMenu();
        $isDisabled = $el->isDisabled();

        if ($isPrintView) {
            if ($isMenu) {
                return '';
            }
        }

        $jsConfirm = $el->getJsConfirm();
        if (null !== $jsConfirm) {
            $el->withAttr('onclick', 'if (!confirm(\'' . $jsConfirm . '\')){event.stopPropagation(); return false;}');
        }

        $href = null;
        $myRequest = null;
        $path_ = null;

        if ($isPrintView) {
        } elseif ($isDisabled) {
        } else {
            $fullUri = $el->isFull();
            if (strlen($fullUri)) {
                $href = $fullUri;
            } else {
                $request_ = $el->getRequest();
                if (null === $request_) {
                    $path_ = $el->getPath();
                    if (null !== $path_) {
                        $params = $el->getParams();
// echo "PATH = '$path_'<br>";
                        $request_ = $this->requestFactory->to($request, $path_, $params);
// _print_r($request);
// _print_r($request_);
// exit;

                    }
                }

                if (null !== $request_) {
                    $params = $el->getParams();
                    list($path, $params) = $this->requestFactory->toUri($request_);
                    $href = $this->href->to($path, $params);
                }
            }
        }

        $label = $el->getLabel();
        foreach (array_keys($label) as $ii) {
            if (is_array($label[$ii]) && (null !== $path_)) {
                $request_ = $request->to($path_, $params);
                $label[$ii] = $this->app->call($label[$ii], $request_);
            }
        }

    // render each part of the label
        $iis = array_keys($label);
        foreach ($iis as $ii) {
            $label[$ii] = $this->ui->render($label[$ii], $request);
            if (null === $label[$ii]) {
                unset($label[$ii]);
            }
        }

        if (count($label) > 1) {
            $iis = array_keys($label);
            foreach ($iis as $ii) {
                if ('<' !== substr($label[$ii], 0, 1)) {
                    $label[$ii] = '<span>' . $label[$ii] . '</span>';
                }
            }
            $label = '<span class="pw-label">' . join('', $label) . '</span>';
            $el->withAttr('class', 'pw-multipart-el');
        } else {
            $label = current($label);
            $label = $this->ui->render($label, $request);
        }

        if ($isMenu) {
            $el->withAttr('class', 'pw-menu');
        }

        $attr = $el->getAttr();
        foreach (array_keys($attr) as $k_) {
            while (is_object($attr[$k_])) {
                $attr[$k_] = $this->ui->render($attr[$k_], $request);
            }
        }

        $targetBlank = (isset($attr['target']) && ('_blank' == $attr['target'])) ? true : false;
        if ($targetBlank) {
            // $el->appendIcon('&nearr;');
            // $el->appendIcon('&rarr;');
        }

        if (null !== $href) {
            $attr['href'] = $href;
        }

        $isDanger = $el->isDanger();
        if ($isDanger) {
            $ret[] = '<strong>';
        }

        $ret[] = '<a ' . Html::attr($attr) . '>';

        $isDeleted = $el->isDeleted();
        if ($isDeleted) {
            $ret[] = '<del>';
        }

        if ((null !== $label) && strlen($label)) {
            $ret[] = $label;
        }

        if ($isDeleted) {
            $ret[] = '</del>';
        }
        $ret[] = '</a>';

        if ($isDanger) {
            $ret[] = '</strong>';
        }

        $ret = join('', $ret);

        return $ret;
    }
}
