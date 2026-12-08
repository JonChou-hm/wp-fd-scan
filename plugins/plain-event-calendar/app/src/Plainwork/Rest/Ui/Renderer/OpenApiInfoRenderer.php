<?php

namespace Plainwork\Rest\Ui\Renderer;

use Plainwork\Http\Request;
use Plainwork\Ui\Component\BlockList;
use Plainwork\Ui\Component\Table;
use Plainwork\Ui\Component\InlineList;
use Plainwork\Ui\Component\HtmlElement;
use Plainwork\Yaml\YamlParser;
use Plainwork\Rest\Ui\Component\OpenApiInfoComponent;

class OpenApiInfoRenderer
{
    public function __invoke(OpenApiInfoComponent $el, Request $request)
    {
        $file = $el->getYamlFile();
        $rootUri = $el->getRootUri();

        $yamlCode = file_get_contents($file);
        $data = YamlParser::YAMLLoadString($yamlCode);

        $ret = (new BlockList())->setSpacing(3);

        foreach ($data['paths'] as $path => $pathMethods) {
            foreach ($pathMethods as $method => $methodInfo) {
                $ret_ = (new BlockList())->setSpacing(1);

                $fullPath = $rootUri . $path;
                $label = new InlineList();
                $label->add(new HtmlElement('h3', strtoupper($method)));
                $label->add(new HtmlElement('h3', $fullPath));
                $ret_->add($label);
                $ret_->add($methodInfo['description']);

                $allParameters = $methodInfo['parameters'] ?? [];
                $parameters = [];
                $parameters['path'] = array_filter($allParameters, fn($e) => ('path' === $e['in']));
                $parameters['query'] = array_filter($allParameters, fn($e) => ('query' === $e['in']));
                $parameters['header'] = array_filter($allParameters, fn($e) => ('header' === $e['in']));

                foreach ($parameters as $in => $thisParameters) {
                    if (!$thisParameters) {
                        continue;
                    }

                    if ('path' === $in) {
                        $label = '__Path parameters__';
                    } elseif ('query' === $in) {
                        $label = '__Query parameters__';
                    } elseif ('header' === $in) {
                        $label = '__Header parameters__';
                    }

                    $params = new Table();
                    $params->setCaption($label);
                    $w = ('header' === $in) ? 4 : 2;
                    $params->withHeadCell('head', 'name')->setContent('__Name__')->setWidth($w);
                    $params->withHeadCell('head', 'required')->setContent('__Required__')->setWidth(1);
                    $params->withHeadCell('head', 'type')->setContent('__Type__')->setWidth(2);
                    $params->withHeadCell('head', 'description')->setContent('__Description__');
                    if ('header' !== $in) {
                        $params->withHeadCell('head', 'default')->setContent('__Default value__')->setWidth(2);
                    }

                    $i = 1;
                    foreach ($thisParameters as $pa) {
                        $requiredContent = (isset($pa['required']) && $pa['required'])  ? '__Yes__' : '__No__';

                        $nameContent = '';
                        $nameContent .= '<b>' . $pa['name'] . '</b>';

                        $descriptionContent = $pa['description'];

                        $typeContent = $pa['schema']['type'];
                        $defaultContent = $pa['schema']['default'] ?? '';

                        $params->withCell($i, 'name')->setContent($nameContent);
                        $params->withCell($i, 'type')->setContent($typeContent);
                        $params->withCell($i, 'required')->setContent($requiredContent);
                        if ('header' !== $in) {
                            $params->withCell($i, 'default')->setContent($defaultContent);
                        }
                        $params->withCell($i, 'description')->setContent($descriptionContent);

                        $i++;
                    }

                    $ret_->add($params);
                }

                $requestBodyContent = $methodInfo['requestBody']['content'] ?? [];
                if ($requestBodyContent) {
                    $requestInfo = new Table();
                    $requestInfo->setCaption('__Request body');
                    $requestInfo->withHeadCell('head', 'type')->setContent('__Type__')->setWidth(4);
                    $requestInfo->withHeadCell('head', 'example')->setContent('__Example__');

                    foreach ($requestBodyContent as $type => $typeArray) {
                        $schema = $typeArray['schema'];

                        if (isset($schema['type']) && ('array' == $schema['type'])) {
                            $schemaId = $schema['items']['$ref'];
                        } else {
                            $schemaId = $schema['$ref'];
                        }

                        $exampleContent = '';
                        if (null !== $schemaId) {
                            $schemaIdArray = explode('/', $schemaId);
                            $lastId = $schemaIdArray[count($schemaIdArray) - 1];
                            $schema = $data['components']['schemas'][$lastId];

                            $example = [];
                            foreach ($schema['properties'] as $propName => $prop) {
                                $example[$propName] = $prop['example'] ?? null;
                            }

                            $exampleContent = '';
                            if ('application/json' === $type) {
                                $exampleContent = json_encode($example);
                                $exampleContent = str_replace('{', "{\n", $exampleContent);
                                $exampleContent = str_replace(',', ",\n", $exampleContent);
                                $exampleContent = str_replace('}', "\n}", $exampleContent);
                                $exampleContent = str_replace(':', ": ", $exampleContent);
                                $exampleContent = '<pre>' . $exampleContent . '</pre>';
                                // $exampleContent = trim($exampleContent);
                                // $exampleContent = '<small><pre><code>' . $exampleContent . '</code></pre></small>';
                            } elseif ('application/x-www-form-urlencoded' === $type) {
                                $exampleContent = http_build_query($example);
                            }
                            $exampleContent = '<small>' . $exampleContent . '</small>';
                        }

                        $requestInfo->withCell($i, 'type')->setContent($type);
                        $requestInfo->withCell($i, 'example')->setContent($exampleContent)
                            ->withAttr('style', [
                                'white-space' => 'wrap',
                                'word-break' => 'break-all',
                                'overflow-wrap' => 'anywhere',
                                ])
                        ;
                    }

                    $ret_->add($requestInfo);
                }

                if (isset($methodInfo['responses'])) {
                    $params = new Table();
                    $params->setCaption('__Responses__');
                    $params->withHeadCell('head', 'name')->setContent('__Code__')->setWidth(2);
                    $params->withHeadCell('head', 'description')->setContent('__Description__')->setWidth(3);
                    $params->withHeadCell('head', 'example')->setContent('__Example__');

                    foreach ($methodInfo['responses'] as $code => $pa) {
                        $nameContent = '';
                        $nameContent .= '<b>' . $code . '</b>';
                        $descriptionContent = $pa['description'];

                        $schemaId = null;
                        if (isset($pa['content']['application/json']['schema'])) {
                            $schema = $pa['content']['application/json']['schema'];
                            if (isset($schema['type']) && ('array' == $schema['type'])) {
                                $schemaId = $schema['items']['$ref'];
                            } else {
                                $schemaId = $schema['$ref'];
                            }
                        }

                        $exampleContent = '';
                        if (null !== $schemaId) {
                            $schemaIdArray = explode('/', $schemaId);
                            $lastId = $schemaIdArray[count($schemaIdArray) - 1];
                            $schema = $data['components']['schemas'][$lastId];

                            $example = [];
                            foreach ($schema['properties'] as $propName => $prop) {
                                $example[$propName] = $prop['example'] ?? null;
                            }

                            $exampleContent = json_encode($example);

                            $exampleContent = str_replace('{', "{\n", $exampleContent);
                            $exampleContent = str_replace(',', ",\n", $exampleContent);
                            $exampleContent = str_replace('}', "\n}", $exampleContent);
                            $exampleContent = str_replace(':', ": ", $exampleContent);
                            // $exampleContent = trim($exampleContent);
                            // $exampleContent = '<small><pre><code>' . $exampleContent . '</code></pre></small>';
                            $exampleContent = '<small><pre>' . $exampleContent . '</pre></small>';
                        }

                        $params->withCell($i, 'name')->setContent($nameContent);
                        $params->withCell($i, 'description')->setContent($descriptionContent);
                        $params->withCell($i, 'example')->setContent($exampleContent);
                    }

                    $ret_->add($params);
                }

                $ret->add($ret_);
            }
        }

        return $ret;
    }
}
