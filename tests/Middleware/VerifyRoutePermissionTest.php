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

namespace Tobento\App\Test\Boot\Middleware;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Tobento\App\User\Exception\PermissionDeniedException;
use Tobento\App\User\Middleware\VerifyRoutePermission;
use Tobento\App\User\User;
use Tobento\Service\Acl\Acl;
use Tobento\Service\Acl\Role;
use Tobento\Service\Container\Container;
use Tobento\Service\Middleware\AutowiringMiddlewareFactory;
use Tobento\Service\Middleware\FallbackHandler;
use Tobento\Service\Middleware\MiddlewareDispatcherInterface;
use Tobento\Service\Middleware\MiddlewareDispatcher;
use Tobento\Service\Routing\MatchedRouteHandler;
use Tobento\Service\Routing\RequestData;
use Tobento\Service\Routing\RouteDispatcher;
use Tobento\Service\Routing\RouteFactory;
use Tobento\Service\Routing\RouteHandler;
use Tobento\Service\Routing\RouteResponseParser;
use Tobento\Service\Routing\Router;
use Tobento\Service\Routing\RouterInterface;
use Tobento\Service\Routing\UrlGenerator;

class VerifyRoutePermissionTest extends TestCase
{
    private function createMiddlewareDispatcher(): MiddlewareDispatcherInterface
    {
        // create response
        $response = (new Psr17Factory())->createResponse(404);

        // create middlware dispatcher
        return new MiddlewareDispatcher(
            new FallbackHandler($response),
            new AutowiringMiddlewareFactory(new Container())
        );
    }
    
    private function createRouter(string $uri): RouterInterface
    {
        $container = new Container();
        
        $router = new Router(
            requestData: new RequestData(method: 'GET', uri: $uri),
            urlGenerator: new UrlGenerator(
                urlBase: 'https://example.com',
                signatureKey: 'a-random-32-character-secret-signature-key',
            ),
            routeFactory: new RouteFactory(),
            routeDispatcher: new RouteDispatcher(container: $container),
            routeHandler: new RouteHandler(container: $container),
            matchedRouteHandler: new MatchedRouteHandler(container: $container),
            routeResponseParser: new RouteResponseParser(),
        );
        
        $router->get(uri: 'resources/{name}/{action}', handler: fn (): string => 'response')->name(name: 'resources.action');
        $router->dispatch();
        
        return $router;
    }
    
    private function createAcl(array $permissions): Acl
    {
        $user = new User();
        $user->setRole(new Role('editor'));
        $user->addPermissions($permissions);
        
        $acl = new Acl();
        $acl->setCurrentUser($user);
        $acl->rule('books.revise');
        $acl->rule('books.approve');
        
        return $acl;
    }
    
    private function handleResourcesActionRequest(VerifyRoutePermission $middleware): int
    {
        $md = $this->createMiddlewareDispatcher();
        $md->add($middleware);
        
        $request = new Psr17Factory()->createServerRequest(method: 'GET', uri: 'foo');
        $request = $request->withAttribute('route.name', 'resources.action');
        
        return $md->handle($request)->getStatusCode();
    }

    public function testHasPermission()
    {
        $md = $this->createMiddlewareDispatcher();
        
        $user = new User();
        $user->setRole(new Role('editor'));
        $user->addPermissions(['article']);
        
        $acl = new Acl();
        $acl->setCurrentUser($user);
        $acl->rule('article');
        
        $md->add(new VerifyRoutePermission(acl: $acl, permissions: ['article.show' => 'article']));
        
        $request = (new Psr17Factory())->createServerRequest(
            method: 'GET',
            uri: 'foo',
        );
        
        $request = $request->withAttribute('route.name', 'article.show');
        $response = $md->handle($request);
        
        $this->assertTrue(true);
    }
    
    public function testFailsIfNoRouteNameFound()
    {
        $this->expectException(PermissionDeniedException::class);
        
        $md = $this->createMiddlewareDispatcher();
        
        $user = new User();
        $user->setRole(new Role('editor'));
        $user->addPermissions(['article']);
        
        $acl = new Acl();
        $acl->setCurrentUser($user);
        $acl->rule('article');
        
        $md->add(new VerifyRoutePermission(
            acl: $acl,
            permissions: ['article.show' => 'article'],
        ));
        
        $request = (new Psr17Factory())->createServerRequest(
            method: 'GET',
            uri: 'foo',
        );
        
        $response = $md->handle($request);
    }

    public function testFailsIfNoPermissionForTheRouteIsDefined()
    {
        $this->expectException(PermissionDeniedException::class);
        
        $md = $this->createMiddlewareDispatcher();
        
        $user = new User();
        $user->setRole(new Role('editor'));
        $user->addPermissions(['article']);
        
        $acl = new Acl();
        $acl->setCurrentUser($user);
        $acl->rule('article');
        
        $md->add(new VerifyRoutePermission(
            acl: $acl,
            permissions: ['article.write' => 'article'],
        ));
        
        $request = (new Psr17Factory())->createServerRequest(
            method: 'GET',
            uri: 'foo',
        );
        
        $request = $request->withAttribute('route.name', 'article.show');
        $response = $md->handle($request);
    }
    
    public function testFailsIfUserHasNoPermission()
    {
        $this->expectException(PermissionDeniedException::class);
        
        $md = $this->createMiddlewareDispatcher();
        
        $user = new User();
        $user->setRole(new Role('editor'));
        
        $acl = new Acl();
        $acl->setCurrentUser($user);
        $acl->rule('article');
        
        $md->add(new VerifyRoutePermission(
            acl: $acl,
            permissions: ['article.show' => 'article'],
        ));
        
        $request = (new Psr17Factory())->createServerRequest(
            method: 'GET',
            uri: 'foo',
        );
        
        $request = $request->withAttribute('route.name', 'article.show');
        $response = $md->handle($request);
    }
    
    public function testAttributesGetsPassedToException()
    {
        $md = $this->createMiddlewareDispatcher();
        
        $user = new User();
        $user->setRole(new Role('editor'));
        $user->addPermissions(['article']);
        
        $acl = new Acl();
        $acl->setCurrentUser($user);
        $acl->rule('article');
        
        $md->add(new VerifyRoutePermission(
            acl: $acl,
            permissions: ['article.show' => 'article'],
            message: 'Custom',
            messageLevel: 'warning',
            redirectRoute: 'login',
            redirectUri: '/login',
        ));
        
        $request = (new Psr17Factory())->createServerRequest(
            method: 'GET',
            uri: 'foo',
        );

        $errorHappened = false;
        
        try {
            $response = $md->handle($request);
        } catch (PermissionDeniedException $e) {
            $errorHappened = true;
            $this->assertSame('Custom', $e->getMessage());
            $this->assertSame('warning', $e->messageLevel());
            $this->assertSame('/login', $e->redirectUri());
            $this->assertSame('login', $e->redirectRoute());
        }
        
        $this->assertTrue($errorHappened);
    }

    public function testProcessMethodPassesIfUserHasPermissionForRouteUriParameterValue(): void
    {
        $statusCode = $this->handleResourcesActionRequest(new VerifyRoutePermission(
            acl: $this->createAcl(permissions: ['books.revise']),
            router: $this->createRouter(uri: 'resources/books/revise'),
            permissions: [
                'resources.action' => [
                    'route_uri_parameter' => 'action',
                    'permissions' => ['revise' => 'books.revise', 'approve' => 'books.approve'],
                ],
            ],
        ));
        
        $this->assertSame(404, $statusCode);
    }
    
    public function testProcessMethodFailsIfUserHasNoPermissionForRouteUriParameterValue(): void
    {
        $this->expectException(PermissionDeniedException::class);
        
        $this->handleResourcesActionRequest(new VerifyRoutePermission(
            acl: $this->createAcl(permissions: ['books.revise']),
            router: $this->createRouter(uri: 'resources/books/approve'),
            permissions: [
                'resources.action' => [
                    'route_uri_parameter' => 'action',
                    'permissions' => ['revise' => 'books.revise', 'approve' => 'books.approve'],
                ],
            ],
        ));
    }
    
    public function testProcessMethodFailsIfRouteUriParameterValueIsNotListed(): void
    {
        $this->expectException(PermissionDeniedException::class);
        
        $this->handleResourcesActionRequest(new VerifyRoutePermission(
            acl: $this->createAcl(permissions: ['books.revise', 'books.approve']),
            router: $this->createRouter(uri: 'resources/books/approve'),
            permissions: [
                'resources.action' => [
                    'route_uri_parameter' => 'action',
                    'permissions' => ['revise' => 'books.revise'],
                ],
            ],
        ));
    }
    
    public function testProcessMethodFailsIfRouteUriParameterIsMissing(): void
    {
        $this->expectException(PermissionDeniedException::class);
        
        $this->handleResourcesActionRequest(new VerifyRoutePermission(
            acl: $this->createAcl(permissions: ['books.revise']),
            router: $this->createRouter(uri: 'resources/books/revise'),
            permissions: [
                'resources.action' => [
                    'route_uri_parameter' => 'type',
                    'permissions' => ['revise' => 'books.revise'],
                ],
            ],
        ));
    }
    
    public function testProcessMethodFailsIfRouteUriParameterConfigIsInvalid(): void
    {
        $this->expectException(PermissionDeniedException::class);
        
        $this->handleResourcesActionRequest(new VerifyRoutePermission(
            acl: $this->createAcl(permissions: ['books.revise']),
            router: $this->createRouter(uri: 'resources/books/revise'),
            permissions: [
                'resources.action' => [
                    'permissions' => ['revise' => 'books.revise'],
                ],
            ],
        ));
    }
    
    public function testProcessMethodFailsForRouteUriParameterIfNoRouterIsSet(): void
    {
        $this->expectException(PermissionDeniedException::class);
        
        $this->handleResourcesActionRequest(new VerifyRoutePermission(
            acl: $this->createAcl(permissions: ['books.revise']),
            permissions: [
                'resources.action' => [
                    'route_uri_parameter' => 'action',
                    'permissions' => ['revise' => 'books.revise'],
                ],
            ],
        ));
    }
}