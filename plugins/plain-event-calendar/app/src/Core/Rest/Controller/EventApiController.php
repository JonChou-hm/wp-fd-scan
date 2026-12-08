<?php

namespace Resplease\Core\Rest\Controller;

use Plainwork\Http\Request;
use Plainwork\Http\Response;
use Plainwork\DateTime\TimeFactory;
use Resplease\Core\Model\Event\Query;
use Resplease\Core\Model\Event\Create;
use Resplease\Core\Model\Event\Delete;
// use Resplease\Core\Finder\EventFinder;
// use Resplease\Core\Service\EventTransformer;
// use Resplease\Core\Command\Event\CreateEvent;
// use Resplease\Core\Command\Event\DeleteEvent;

class EventApiController
{
    public $query = Query::class;
    public $timeFactory = TimeFactory::class;
    public $createEventCommand = Create::class;
    public $deleteEventCommand = Delete::class;
    // public $eventTransformer = EventTransformer::class;

    public function get(Request $request)
    {
        $c = $this->query->criteria();

        $limit = $request->queryParam('limit');
        $offset = $request->queryParam('offset');
        if ($limit) {
            $c = $c->limit($limit);
        }
        if ($offset) {
            $c = $c->offset($offset);
        }

        // $c = $c->orderDesc('startDate');

        $ret = $this->query->find($c);
        $ret = array_values(array_map([$this, 'eventToArray'], $ret));

        return $ret;
    }

    public function getById(Request $request)
    {
        $id = $request->queryParam('id');
        if (!$id) {
            return (new Response(404));
        }

        $m = $this->query->get($id);
        if (!$m) {
            return (new Response(404));
        }
        $ret = $this->eventToArray($m);

        return $ret;
    }

    public function deleteById(Request $request)
    {
        $id = $request->queryParam('id');
        $m = $this->query->get($id);
        if (!$m) {
            return (new Response(404));
        }

        $this->deleteEventCommand->run($id);

        return (new Response(200));
    }

    public function post(Request $request)
    {
        $a = $request->getParsedBody();

        $cmd = $this->createEventCommand->blank();

        if (isset($a['title'])) {
            $cmd->title = $a['title'];
        }
        if (isset($a['startDate'])) {
            $cmd->d1 = $this->timeFactory->fromString($a['startDate']);
        }
        if (isset($a['endDate'])) {
            $cmd->d2 = $this->timeFactory->fromString($a['endDate']);
        }
        if (isset($a['description'])) {
            $cmd->description = $a['description'];
        }

        $errors = $this->createEventCommand->errors($cmd);
        if ($errors) {
            return (new Response(400))->withBody($errors);
        }

        $id = $this->createEventCommand->run($cmd);

        $m = $this->query->get($id);
        $ret = $this->eventToArray($m);

        return $ret;
    }

    private function eventToArray(object $m): array
    {
        $ret = [
            'id' => $m->id,
            'title' => $m->title,
            'description' => $m->description,
            'startDate' => $m->startDate->format('Y-m-d'),
            'endDate' => $m->endDate->format('Y-m-d'),
            'status' => $m->stateId,
        ];

        return $ret;
    }
}
