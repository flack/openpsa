<?php
/**
 * @package openpsa.test
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/gpl.html GNU General Public License
 */

use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface;

/**
 * CSRF token storage that uses the mock session during test runs
 *
 * @package openpsa.test
 */
class mock_csrf_token_storage implements TokenStorageInterface
{
    public function getToken(string $tokenId): string
    {
        return (string) midcom::get()->session->get('_csrf/' . $tokenId);
    }

    public function setToken(string $tokenId, string $token): void
    {
        midcom::get()->session->set('_csrf/' . $tokenId, $token);
    }

    public function removeToken(string $tokenId): ?string
    {
        return midcom::get()->session->remove('_csrf/' . $tokenId);
    }

    public function hasToken(string $tokenId): bool
    {
        return midcom::get()->session->has('_csrf/' . $tokenId);
    }
}
