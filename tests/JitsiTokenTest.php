<?php
/**
 * Tests for the JWT token of the Jitsi backend
 *
 * A Jitsi server with JWT authentication gets a signed token appended to the meeting url, it needs the
 * application id and secret configured in the status app. Without a secret (eg. a public Jitsi server like
 * meet.jit.si, the default of an unconfigured install) the url has no token and nothing is logged.
 *
 * @link http://www.egroupware.org
 * @package status
 * @subpackage tests
 * @license http://opensource.org/licenses/gpl-license.php GPL - GNU General Public License
 */

namespace EGroupware\Status;

use EGroupware\Api;
use EGroupware\Api\LoggedInTest;
use EGroupware\Status\Videoconference\Backends\Jitsi;

require_once realpath(__DIR__ . '/../../api/tests/LoggedInTest.php');

class JitsiTokenTest extends LoggedInTest
{
	/**
	 * Videoconference configuration of the status app before the test
	 *
	 * @var ?array
	 */
	protected $orig_videoconference;

	protected function setUp() : void
	{
		parent::setUp();

		$this->orig_videoconference = Api\Config::read('status')['videoconference'] ?? null;
	}

	protected function tearDown() : void
	{
		Api\Config::save_value('videoconference', $this->orig_videoconference, 'status');

		parent::tearDown();
	}

	/**
	 * Configure the Jitsi backend
	 *
	 * @param array $jitsi values for keys 'jitsi_domain', 'jitsi_application_id', 'jitsi_application_secret'
	 */
	protected function configure(array $jitsi) : void
	{
		Api\Config::save_value('videoconference', ['backend' => 'Jitsi', 'jitsi' => $jitsi], 'status');
	}

	/**
	 * Meeting url of a new backend instance
	 *
	 * @param ?string $logged on return what PHP's error_log() got while the backend was created
	 * @return string
	 */
	protected function meetingUrl(?string &$logged=null) : string
	{
		$log = tempnam(sys_get_temp_dir(), 'jitsi-token-test');
		$orig_error_log = ini_set('error_log', $log);
		try
		{
			$jitsi = new Jitsi('room', ['user' => ['name' => 'Test']]);
		}
		finally
		{
			ini_set('error_log', $orig_error_log);
			$logged = file_get_contents($log);
			unlink($log);
		}
		return $jitsi->getMeetingUrl();
	}

	/**
	 * Without a secret the url has no token and nothing is logged
	 */
	public function testNoSecretNoToken() : void
	{
		$this->configure(['jitsi_domain' => 'jitsi.example.org', 'jitsi_application_id' => 'test']);

		$url = $this->meetingUrl($logged);

		$this->assertStringStartsWith('https://jitsi.example.org/room#', $url);
		$this->assertStringNotContainsString('jwt=', $url);
		$this->assertSame('', $logged, 'nothing logged');
	}

	/**
	 * With application id and secret the url carries a token for the room, signed with the secret
	 */
	public function testSecretGivesToken() : void
	{
		$secret = str_repeat('s', 32);
		$this->configure([
			'jitsi_domain' => 'jitsi.example.org',
			'jitsi_application_id' => 'test',
			'jitsi_application_secret' => $secret,
		]);

		$url = $this->meetingUrl();

		$this->assertMatchesRegularExpression('#^https://jitsi\.example\.org/room\?jwt=([\w-]+)\.([\w-]+)\.([\w-]+)\##', $url);
		preg_match('#\?jwt=(([\w-]+)\.([\w-]+))\.([\w-]+)\##', $url, $matches);
		$payload = json_decode(base64_decode(strtr($matches[3], '-_', '+/')), true);
		$this->assertSame('test', $payload['iss']);
		$this->assertSame('room', $payload['room']);
		$signature = rtrim(strtr(base64_encode(hash_hmac('sha256', $matches[1], $secret, true)), '+/', '-_'), '=');
		$this->assertSame($signature, $matches[4], 'signed with the configured secret');
	}
}
