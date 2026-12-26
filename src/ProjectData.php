<?php

namespace Violinist\ProjectData;

use Drupal\violinist_projects\ProjectNode;
use Drupal\violinist_teams\TeamNode;
use Symfony\Component\Dotenv\Dotenv;

class ProjectData
{

    /**
     * The nid.
     *
     * @var int
     */
    protected $nid;

    /**
     * The php version.
     *
     * @var string
     */
    protected $phpVersion;

    /**
     * @var string
     */
    protected $customPrMessage;

    /**
     * Roles for the project, inherited from the user.
     *
     * @var array
     */
    protected $roles;

    /**
     * Should we update all?
     *
     * @var bool
     */
    protected $updateAll;

    /**
     * Either a path to a directory (without the last slash) or null (means root).
     *
     * @var string|null
     */
    protected $composerJsonDir;

    /**
     * ENV string.
     *
     * @var string
     */
    protected $envString;

    /**
     * @return string
     */
    public function getEnvString()
    {
        return $this->envString;
    }

    /**
     * Get the variables as an array, the same way as the runner reads them.
     *
     * There is one variable per line, and the names and values are kept exactly
     * as they were written. So quotes, "$" and "#" have no special meaning.
     *
     * If a variable is there twice, the first one is used. Unless it is empty or
     * "0", since the runner only skips variables that already have a value.
     *
     * @return array<string, string>
     *   The values, keyed by name. Note that PHP converts a name that is only
     *   digits to an integer.
     */
    public function getEnvVariables() : array
    {
        $variables = [];
        foreach (self::splitLines((string) $this->getEnvString()) as $line) {
            $parts = explode('=', $line, 2);
            // A variable without a name can not be exported.
            if (count($parts) !== 2 || $parts[0] === '') {
                continue;
            }
            if (!empty($variables[$parts[0]])) {
                continue;
            }
            $variables[$parts[0]] = $parts[1];
        }
        return $variables;
    }

    /**
     * Get the variables as an array, parsed as a dotenv file.
     *
     * If something in there is not valid in a dotenv file, only the lines that
     * are not valid are skipped. So one bad line, for example from the team, does
     * not make us lose all of the other variables.
     *
     * @deprecated Use ::getEnvVariables instead. This does not give the same
     *   values as the runner uses. For example, it removes the quotes from JSON
     *   that is not inside of quotes, and it runs commands inside of "$()".
     */
    public function getEnvArray() : array
    {
        $env = (string) $this->getEnvString();
        $dotenv_data = new Dotenv();
        try {
            return $dotenv_data->parse($env);
        } catch (\Throwable $e) {
            $variables = [];
            foreach (self::splitLines($env) as $line) {
                try {
                    $variables = array_replace($variables, $dotenv_data->parse($line));
                } catch (\Throwable $e) {
                    continue;
                }
            }
            return $variables;
        }
    }

    /**
     * @param string $envString
     */
    public function setEnvString($envString)
    {
        $this->envString = $envString;
    }

    /**
     * @return string|null
     */
    public function getComposerJsonDir()
    {
        return $this->composerJsonDir;
    }

    /**
     * @param string|null $composerJsonDir
     */
    public function setComposerJsonDir($composerJsonDir)
    {
        $this->composerJsonDir = $composerJsonDir;
    }

    /**
     * @return array
     */
    public function getRoles()
    {
        return $this->roles;
    }

    /**
     * @param array $roles
     */
    public function setRoles($roles)
    {
        $this->roles = $roles;
    }

    /**
     * @return string
     */
    public function getCustomPrMessage()
    {
        return $this->customPrMessage;
    }

    /**
     * @param string $customPrMessage
     */
    public function setCustomPrMessage($customPrMessage)
    {
        $this->customPrMessage = $customPrMessage;
    }

    /**
     * Get the nid.
     *
     * @return int
     *   Nid.
     */
    public function getNid()
    {
        return $this->nid;
    }

    public function shouldUpdateAll()
    {
        return $this->updateAll;
    }

    /**
     * Set the nid.
     *
     * @param int $nid
     *   A nid.
     */
    public function setNid($nid)
    {
        $this->nid = $nid;
    }

    /**
     * Get the php version.
     *
     * @return string
     *   The php version.
     */
    public function getPhpVersion()
    {
        return $this->phpVersion;
    }

    /**
     * Set the php version.
     *
     * @param string $phpVersion
     *   The php version.
     */
    public function setPhpVersion($phpVersion)
    {
        $this->phpVersion = $phpVersion;
    }

    /**
     * Set the update all flag.
     */
    public function setUpdateAll($update)
    {
        $this->updateAll = (bool) $update;
    }

    /**
     * Create an object from a node.
     *
     * @param \Drupal\violinist_projects\ProjectNode $node
     *   A project node.
     *
     * @return \Violinist\ProjectData\ProjectData
     *   A new project.
     */
    public static function fromNode($node)
    {
        $p = new self();
        $p->setNid($node->id());
        $p->setPhpVersion('7.0');
        if ($node->hasField('field_pull_request_template') && !$node->get('field_pull_request_template')->isEmpty()) {
            $p->setCustomPrMessage($node->get('field_pull_request_template')->first()->getString());
        }
        if (!$p->getCustomPrMessage()) {
            // See if we have a default one on the team.
            $team = $node->getTeam();
            if ($team && $team->hasField('field_pull_request_template') && !$team->get('field_pull_request_template')->isEmpty()) {
                $p->setCustomPrMessage($team->get('field_pull_request_template')->first()->getString());
            }
        }
        if ($node->hasField('field_php_version') && !$node->get('field_php_version')->isEmpty()) {
            $p->setPhpVersion($node->get('field_php_version')->first()->getString());
        }
        if ($node->hasField('field_composer_json_path') && !$node->get('field_composer_json_path')->isEmpty()) {
            $directory = $node->get('field_composer_json_path')->first()->getString();
            $p->setComposerJsonDir($directory);
        }
        $owner = $node->getOwner();
        if ($owner) {
            $p->setRoles($owner->getRoles());
        }
        $project_env = '';
        if ($node->hasField('field_environment_variables') && !$node->get('field_environment_variables')->isEmpty()) {
            $project_env = (string) $node->get('field_environment_variables')->first()->getString();
        }
        $team = $node->getTeam();
        $team_env = $team instanceof TeamNode ? $team->getEnvironmentVariables() : [];
        $p->setEnvString(self::mergeEnv($project_env, $team_env));
        return $p;
    }

    /**
     * Merge the variables of the team into the ones from the project.
     *
     * A team variable that is also set on the project is left out completely,
     * instead of relying on the order of the lines. This is because the consumers
     * do not agree on which one wins if a variable is there twice: The runner uses
     * the first one, while ::getEnvArray uses the last one.
     *
     * The variables of the project are kept exactly as they were written. Note
     * that values spanning several lines are not supported by the runner. Here,
     * a line inside of such a value counts as a variable if it looks like one.
     *
     * @param string $project_env
     *   The variables of the project, one per line.
     * @param array<string, string> $team_env
     *   The variables of the team, keyed by name.
     *
     * @return string
     *   The merged variables, one per line.
     */
    private static function mergeEnv(string $project_env, array $team_env) : string
    {
        foreach (self::splitLines($project_env) as $line) {
            if (strpos($line, '=') === false) {
                continue;
            }
            // The runner does not support "export" in front of the name. So a line
            // like that does not override the variable from the team.
            unset($team_env[trim(explode('=', $line, 2)[0])]);
        }
        $merged = $project_env;
        foreach ($team_env as $key => $value) {
            if ($merged !== '' && !in_array(substr($merged, -1), ["\n", "\r"], true)) {
                $merged .= "\n";
            }
            $merged .= $key . '=' . $value;
        }
        return $merged;
    }

    /**
     * Split into lines, the same way as the runner does it.
     *
     * @return string[]
     */
    private static function splitLines(string $env) : array
    {
        return preg_split('/\r\n|\n|\r/', $env) ?: [];
    }
}
