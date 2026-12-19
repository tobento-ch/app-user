<?php

/**
 * TOBENTO
 *
 * @copyright   Tobias Strub, TOBENTO
 * @license     MIT License, see LICENSE file distributed with this source code.
 * @author      Tobias Strub
 * @link        https://www.tobento.ch
 */

declare(strict_types=1);

namespace Tobento\App\User\Middleware;

use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tobento\Service\Acl\AclInterface;
use Tobento\Service\Routing\RouterInterface;
use Tobento\App\User\Exception\PermissionDeniedException;

/**
 * VerifyRoutePermission
 */
class VerifyRoutePermission implements MiddlewareInterface
{
    /**
     * Create a new VerifyRoutePermission.
     *
     * @param AclInterface $acl
     * @param null|RouterInterface $router Required for permissions per route uri parameter.
     * @param array<string, string|array{route_uri_parameter: string, permissions: array<string, string>}> $permissions
     *        E.g ['route.name' => 'permission'] or per value of a route uri parameter
     *        ['route.name' => ['route_uri_parameter' => 'action', 'permissions' => ['revise' => 'permission']]]
     * @param string $message
     * @param string $messageLevel
     * @param null|string $redirectUri
     * @param null|string $redirectRoute
     */
    public function __construct(
        protected AclInterface $acl,
        protected null|RouterInterface $router = null,
        protected array $permissions = [],
        protected string $message = '',
        protected string $messageLevel = '',
        protected null|string $redirectUri = null,
        protected null|string $redirectRoute = null,
    ) {}
    
    /**
     * Process the middleware.
     *
     * @param ServerRequestInterface $request
     * @param RequestHandlerInterface $handler
     * @return ResponseInterface
     * @throws PermissionDeniedException
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $routeName = $request->getAttribute('route.name');
        
        if (!is_string($routeName)) {
            throw new PermissionDeniedException(
                permission: '',
                message: $this->message,
                messageLevel: $this->messageLevel,
                redirectUri: $this->redirectUri,
                redirectRoute: $this->redirectRoute,
                reason: 'No route name found to determine permission',
            );
        }
        
        $permission = $this->permissions[$routeName] ?? null;
        
        // Permissions per value of a route uri parameter, e.g. the action of a dynamic route:
        if (is_array($permission)) {
            $permission = $this->findParameterPermission($permission);
        }
        
        if (!is_string($permission)) {
            throw new PermissionDeniedException(
                permission: '',
                message: $this->message,
                messageLevel: $this->messageLevel,
                redirectUri: $this->redirectUri,
                redirectRoute: $this->redirectRoute,
                reason: sprintf('No permission specified for the route %s', $routeName),
            );
        }
        
        if ($this->acl->cant($permission)) {
            throw new PermissionDeniedException(
                permission: $permission,
                message: $this->message,
                messageLevel: $this->messageLevel,
                redirectUri: $this->redirectUri,
                redirectRoute: $this->redirectRoute,
            );
        }
        
        return $handler->handle($request);
    }
    
    /**
     * Returns the permission for the value of the configured route uri parameter, or null if none.
     *
     * @param array<array-key, mixed> $config
     * @return null|string
     */
    protected function findParameterPermission(array $config): null|string
    {
        $parameter = $config['route_uri_parameter'] ?? null;
        $permissions = $config['permissions'] ?? null;
        
        if (!is_string($parameter) || !is_array($permissions)) {
            return null;
        }
        
        $parameters = $this->router?->getMatchedRoute()?->getParameter('request_parameters');
        $value = is_array($parameters) ? ($parameters[$parameter] ?? null) : null;
        
        if (!is_string($value)) {
            return null;
        }
        
        $permission = $permissions[$value] ?? null;
        
        return is_string($permission) ? $permission : null;
    }
}