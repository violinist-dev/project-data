<?php

namespace Violinist\ProjectData\Tests\Unit;

/**
 * Stands in for the Drupal team node, which can not be autoloaded here.
 */
class DummyTeamNode extends DummyNode
{
    /**
     * @var array<string, string>
     */
    private $environmentVariables = [];

    /**
     * @param array<string, string> $variables
     */
    public function setEnvironmentVariables(array $variables) : void
    {
        $this->environmentVariables = $variables;
    }

    public function getEnvironmentVariables()
    {
        return $this->environmentVariables;
    }
}
