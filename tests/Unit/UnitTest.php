<?php

namespace Violinist\ProjectData\Tests\Unit;

use Drupal\violinist_teams\TeamNode;
use PHPUnit\Framework\TestCase;
use Violinist\ProjectData\ProjectData;

class UnitTest extends TestCase
{
    public static function setUpBeforeClass() : void
    {
        if (!class_exists(TeamNode::class)) {
            class_alias(DummyTeamNode::class, TeamNode::class);
        }
    }

    public function testCustomPrMessage()
    {
        $data = new ProjectData();
        $this->assertTrue(!$data->getCustomPrMessage());
        $data->setCustomPrMessage('message');
        $this->assertEquals('message', $data->getCustomPrMessage());
    }

    public function testFromNode()
    {
        $node = new DummyNode();
        $node->set('nid', 1);
        $data = ProjectData::fromNode($node);
        $this->assertEquals(1, $data->getNid());
        $this->assertEquals('7.0', $data->getPhpVersion());
        $this->assertTrue(!$data->getCustomPrMessage());
    }

    public function testFromNodeWithCustomPrMessage()
    {
        $node = new DummyNode();
        $node->set('nid', 1);
        $node->set('field_pull_request_template', 'eirik test template');
        $data = ProjectData::fromNode($node);
        $this->assertEquals(1, $data->getNid());
        $this->assertEquals('7.0', $data->getPhpVersion());
        $this->assertEquals('eirik test template', $data->getCustomPrMessage());
    }

    public function testFromNodeWithCustomPrMessageInTeam()
    {
        $node = new DummyNode();
        $node->set('nid', 1);
        $team_node = new DummyNode();
        $team_node->set('field_pull_request_template', 'eirik test template team');
        $node->set('team', $team_node);
        $data = ProjectData::fromNode($node);
        $this->assertEquals(1, $data->getNid());
        $this->assertEquals('7.0', $data->getPhpVersion());
        $this->assertEquals('eirik test template team', $data->getCustomPrMessage());
    }

    public function testFromNodeWithOverriddenAndTeam()
    {
        $node = new DummyNode();
        $node->set('nid', 1);
        $node->set('field_pull_request_template', 'eirik test template');
        $team_node = new DummyNode();
        $team_node->set('field_pull_request_template', 'eirik test template team');
        $node->set('team', $team_node);
        $data = ProjectData::fromNode($node);
        $this->assertEquals(1, $data->getNid());
        $this->assertEquals('7.0', $data->getPhpVersion());
        $this->assertEquals('eirik test template', $data->getCustomPrMessage());
    }

    public function testFromNodeWithPhpVersion()
    {
        $node = new DummyNode();
        $node->set('nid', 1);
        $node->set('field_php_version', '7.2');
        $data = ProjectData::fromNode($node);
        $this->assertEquals(1, $data->getNid());
        $this->assertEquals('7.2', $data->getPhpVersion());
    }

    public function testFromNodeWithRoles()
    {
        $node = new DummyNode();
        $node->set('nid', 1);
        $node->set('roles', ['role1', 'role2']);
        $data = ProjectData::fromNode($node);
        $this->assertEquals(1, $data->getNid());
        $this->assertEquals(['role1', 'role2'], $data->getRoles());
    }

    public function testFromNodeWithEnv()
    {
        $node = new DummyNode();
        $node->set('field_environment_variables', 'FOO=bar');
        $data = ProjectData::fromNode($node);
        self::assertEquals(['FOO' => 'bar'], $data->getEnvArray());
    }

    /**
     * Test that team variables are kept, but can be overridden in the project.
     *
     * @dataProvider mergedEnvProvider
     */
    public function testFromNodeWithTeamEnv(?string $project_env, array $team_env, string $expected)
    {
        $team = new DummyTeamNode();
        $team->setEnvironmentVariables($team_env);
        $node = new DummyNode();
        $node->set('field_pull_request_template', 'template');
        if ($project_env !== null) {
            $node->set('field_environment_variables', $project_env);
        }
        $node->set('team', $team);
        self::assertSame($expected, ProjectData::fromNode($node)->getEnvString());
    }

    public static function mergedEnvProvider() : array
    {
        $auth = 'COMPOSER_AUTH={"github-oauth":{"github.com":"token=1"}}';
        return [
            'nothing set' => [null, [], ''],
            'only team' => [null, ['A' => '1', 'B' => '2'], "A=1\nB=2"],
            'only project' => ['A=1', [], 'A=1'],
            'different variables' => [$auth, ['A' => '1'], $auth . "\nA=1"],
            'project overrides one' => ['B=3', ['A' => '1', 'B' => '2'], "B=3\nA=1"],
            'project overrides with empty value' => ['B=', ['A' => '1', 'B' => '2'], "B=\nA=1"],
            'windows newlines and blank lines' => [
                "B=3\r\n\r\nC=4\r\n",
                ['A' => '1', 'C' => '2'],
                "B=3\r\n\r\nC=4\r\nA=1",
            ],
            'similar names are not overridden' => ['AB=3', ['A' => '1'], "AB=3\nA=1"],
            'only blank lines in project' => ["\n", ['A' => '1'], "\nA=1"],
            'project is not changed without a team' => ["\nB=3\r\n\n", [], "\nB=3\r\n\n"],
            'export does not override' => ['export B=3', ['B' => '2'], "export B=3\nB=2"],
            'commented out in project' => ["#B=3\n# B=4", ['B' => '2'], "#B=3\n# B=4\nB=2"],
            'blank lines in a quoted value' => ["KEY=\"a\n\nb\"", ['A' => '1'], "KEY=\"a\n\nb\"\nA=1"],
        ];
    }

    /**
     * Test that one bad team variable does not affect the other variables.
     *
     * @dataProvider invalidDotenvProvider
     */
    public function testEnvArrayWithInvalidTeamVariable(string $name, string $value)
    {
        $team = new DummyTeamNode();
        $team->setEnvironmentVariables([$name => $value, 'LAST' => '1']);
        $node = new DummyNode();
        $node->set('field_pull_request_template', 'template');
        $node->set('field_environment_variables', "FOO=first\nexport BAR=2\nFOO=bar");
        $node->set('team', $team);
        $data = ProjectData::fromNode($node);
        self::assertSame(['FOO' => 'bar', 'BAR' => '2', 'LAST' => '1'], $data->getEnvArray());
        self::assertStringContainsString($name . '=' . $value, $data->getEnvString());
    }

    public static function invalidDotenvProvider() : array
    {
        return [
            'spaces in value' => ['OPTS', '-d memory_limit=1G -v'],
            'unclosed command' => ['P', 'a$(b'],
            'json with spaces' => ['COMPOSER_AUTH', '{"github-oauth": {"github.com": "token"}}'],
            'hyphen in name' => ['MY-VAR', '1'],
        ];
    }

    public function testEnvArrayExportDoesNotOverride()
    {
        $team = new DummyTeamNode();
        $team->setEnvironmentVariables(['B' => '2']);
        $node = new DummyNode();
        $node->set('field_pull_request_template', 'template');
        $node->set('field_environment_variables', 'export B=3');
        $node->set('team', $team);
        self::assertSame(['B' => '2'], ProjectData::fromNode($node)->getEnvArray());
    }

    /**
     * Test that the variables are read the same way as in the runner.
     *
     * @dataProvider envVariablesProvider
     */
    public function testEnvVariables(?string $env, array $expected)
    {
        $data = new ProjectData();
        if ($env !== null) {
            $data->setEnvString($env);
        }
        self::assertSame($expected, $data->getEnvVariables());
    }

    public static function envVariablesProvider() : array
    {
        $json = '{"github-oauth": {"github.com":"token=1"}}';
        return [
            'not set' => [null, []],
            'empty' => ['', []],
            'json' => ['COMPOSER_AUTH=' . $json, ['COMPOSER_AUTH' => $json]],
            'quotes are kept' => ["A=\"1\"\nB='2'", ['A' => '"1"', 'B' => "'2'"]],
            'dollar' => ['A=abc$def', ['A' => 'abc$def']],
            'command is not run' => ['A=$(echo ran)', ['A' => '$(echo ran)']],
            'hash in value' => ['A=abc #def', ['A' => 'abc #def']],
            'spaces are kept' => ['A= two words ', ['A' => ' two words ']],
            'all kinds of newlines' => ["A=1\r\nB=2\rC=3\n\nD=4\n", ['A' => '1', 'B' => '2', 'C' => '3', 'D' => '4']],
            'lines without a variable' => ["A\n=1\nB=2", ['B' => '2']],
            'empty value' => ['A=', ['A' => '']],
            'first one is used' => ["A=1\nA=2", ['A' => '1']],
            'first one is empty' => ["A=\nA=2", ['A' => '2']],
            'first one is 0' => ["A=0\nA=2", ['A' => '2']],
            'export is not supported' => ['export A=1', ['export A' => '1']],
            'comments are not supported' => ['# A=1', ['# A' => '1']],
        ];
    }

    public function testEnvVariablesFromProjectAndTeam()
    {
        $team = new DummyTeamNode();
        $team->setEnvironmentVariables(['A' => 'team', 'B' => 'team']);
        $node = new DummyNode();
        $node->set('field_pull_request_template', 'template');
        $node->set('field_environment_variables', 'B=project');
        $node->set('team', $team);
        self::assertSame(['B' => 'project', 'A' => 'team'], ProjectData::fromNode($node)->getEnvVariables());
    }

    public function testEnvArrayWithoutEnv()
    {
        self::assertSame([], (new ProjectData())->getEnvArray());
    }
}
