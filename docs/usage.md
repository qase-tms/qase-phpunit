# Qase PHPUnit Reporter - Usage Guide

This guide covers all available annotations and methods for using the Qase PHPUnit Reporter.

## Table of Contents

- [Annotations](#annotations)
  - [QaseId](#qaseid)
  - [QaseIds](#qaseids)
  - [Title](#title)
  - [Suite](#suite)
  - [Field](#field)
  - [Tags](#tags)
  - [Parameter](#parameter)
  - [Data provider arguments](#data-provider-arguments)
- [Methods](#methods)
  - [Qase::comment()](#qasecomment)
  - [Qase::title()](#qasetitle)
  - [Qase::attach()](#qaseattach)
- [Tests that do not run](#tests-that-do-not-run)
- [Groups and incomplete tests](#groups-and-incomplete-tests)
- [Examples](#examples)
- [Configuration](#configuration)
- [Running Tests](#running-tests)

## Annotations

### QaseId

Links a test method to a specific Qase test case by ID.

**Target:** Method only  
**Repeatable:** No

```php
#[QaseId(123)]
public function testUserLogin(): void
{
    // Test implementation
}
```

### QaseIds

Links a test method to multiple Qase test cases by IDs.

**Target:** Method only  
**Repeatable:** No

```php
#[QaseIds([1, 2, 3])]
public function testMultipleScenarios(): void
{
    // Test implementation
}
```

**Note:** All IDs must be integers. A non-integer value throws an `InvalidArgumentException`, and the test is not
reported to Qase.

### Title

Sets a custom title for the test case in Qase.

**Target:** Method only  
**Repeatable:** No

```php
#[Title('User Login with Valid Credentials')]
public function testUserLogin(): void
{
    // Test implementation
}
```

### Suite

Assigns the test to one or more test suites in Qase.

**Target:** Method and Class  
**Repeatable:** Yes

```php
// Single suite
#[Suite('Authentication')]
public function testUserLogin(): void
{
    // Test implementation
}

// Multiple suites
#[
    Suite('Authentication'),
    Suite('User Management')
]
public function testUserLogin(): void
{
    // Test implementation
}

// Class-level suite (applies to all methods)
#[Suite('API Tests')]
class ApiTest extends TestCase
{
    // All test methods will be assigned to 'API Tests' suite
}
```

### Field

Adds custom fields to the test case in Qase.

**Target:** Method and Class  
**Repeatable:** Yes

```php
#[
    Field('description', 'Tests user login functionality'),
    Field('severity', 'high'),
    Field('priority', 'P1')
]
public function testUserLogin(): void
{
    // Test implementation
}
```

### Tags

Adds tags to the test case in Qase.

**Target:** Method and Class
**Repeatable:** Yes

```php
use Qase\PHPUnitReporter\Attributes\Tags;

// Single attribute with multiple tags
#[Tags('smoke', 'regression')]
public function testUserLogin(): void
{
    // Test implementation
}

// Multiple Tags attributes (accumulated)
#[Tags('smoke')]
#[Tags('regression')]
public function testUserLogin(): void
{
    // Test implementation
}

// Class-level + method-level (merged)
#[Tags('smoke')]
class AuthTest extends TestCase
{
    #[Tags('regression')]
    public function testLogin(): void
    {
        // This test will have tags: ['smoke', 'regression']
    }

    public function testLogout(): void
    {
        // This test will have tags: ['smoke']
    }
}
```

### Parameter

Adds parameters to the test case in Qase.

**Target:** Method only  
**Repeatable:** Yes

```php
#[
    Parameter('username', 'test@example.com'),
    Parameter('password', 'password123'),
    Parameter('browser', 'chrome')
]
public function testUserLogin(): void
{
    // Test implementation
}
```

### Data provider arguments

The arguments of a data set become parameters when the test takes its data from `#[DataProvider('method')]` and
`method` is a public static method of the same test class. Data from `#[DataProviderExternal]`, `#[TestWith]`,
`#[TestWithJson]` or a `@dataProvider` docblock is not turned into parameters.

Parameter names come from the keys inside a data set: `'chrome' => ['browser' => 'chrome']` gives the parameter
`browser`. A positional argument becomes `param0`, `param1`, and so on. The key of the data set itself (`'chrome'`
above) is not a parameter name. A positional data set made of name/value pairs, such as `['browser', 'chrome']`, is read
as `browser = chrome` when every name is a string of at least three letters, digits or underscores.

The reporter turns each value into a string:

- a scalar stays as it is; `false` becomes `false` and a blank string becomes `empty`, because Qase rejects an empty value;
- an array becomes JSON;
- an exception becomes `Class: message`, without the stack trace;
- a Mockery or PHPUnit mock becomes `mock of <mocked type>`;
- another object uses its `__toString()`, or JSON otherwise; an object with no public data takes the data set name;
- a value longer than 500 characters is cut after 500 characters and ends with `...`.

Qase keeps every value a parameter ever had. Keep provider values the same between runs: no clock, no random data
and no fresh ciphertext inside a provider. Build such values in the test method instead.

As a safety net the reporter calls the provider twice for every test and compares the two results. A parameter
whose value differs between the two calls is sent as the data set name.

## Methods

### Qase::comment()

Adds a comment to the current test case.

```php
public function testUserLogin(): void
{
    Qase::comment("Starting user login test");
    
    // Test implementation
    
    Qase::comment("User login test completed successfully");
}
```

### Qase::title()

Sets the title of the current test at runtime. It replaces the method name and the `#[Title]` attribute.

```php
public function testCheckout(): void
{
    Qase::title('Checkout with a saved card');

    // Test implementation
}
```

### Qase::attach()

Adds attachments to the current test case. Supports multiple formats:

#### File Attachment (Single File)

```php
public function testWithScreenshot(): void
{
    // Take screenshot
    $screenshotPath = '/path/to/screenshot.png';
    
    Qase::attach($screenshotPath);
}
```

#### Multiple File Attachments

```php
public function testWithMultipleFiles(): void
{
    $files = [
        '/path/to/screenshot.png',
        '/path/to/log.txt',
        '/path/to/data.json'
    ];
    
    Qase::attach($files);
}
```

#### Content Attachment

```php
public function testWithContent(): void
{
    $attachment = (object) [
        'title' => 'Test Data',
        'content' => '{"user": "test", "status": "active"}',
        'mime' => 'application/json'
    ];
    
    Qase::attach($attachment);
}
```

`content` is required. An object without `content`, or with a non-scalar `content`, is ignored. `title` defaults to
`attachment`.

## Tests that do not run

PHPUnit runs none of the tests of a class when its `setUpBeforeClass()` method or `#[BeforeClass]` hook fails or marks
the class skipped. The reporter still sends every test of that class:

- a failed hook reports each test as `failed` (assertion) or `invalid` (any other error), with the message
  `<hook method>() failed: <error>` (for example `setUpBeforeClass() failed: Connection refused`) and the hook's
  stack trace;
- a hook that calls `markTestSkipped()` reports each test as `skipped` with the skip message.

## Groups and incomplete tests

Two options, both off by default, change how PHPUnit's own metadata is reported (see the
[configuration reference](https://github.com/qase-tms/qase-php-commons/blob/main/README.md#framework-options)):

- `framework.tagsFromGroups` (`QASE_FRAMEWORK_TAGS_FROM_GROUPS=true`): the `#[Group]` and `#[Ticket]` values of the
  test method and its class (and `@group` before PHPUnit 12) are sent as Qase tags, merged with `#[Tags]` without
  duplicates;
- `framework.incompleteAsSkipped` (`QASE_FRAMEWORK_INCOMPLETE_AS_SKIPPED=true`): a test that calls
  `markTestIncomplete()` is reported as `skipped` instead of `failed`.

```php
#[Group('api')]
class ApiTest extends TestCase
{
    #[Group('smoke'), Tags('critical')]
    public function testHealth(): void {} // tags: critical, smoke, api
}
```

## Examples

### Complete Example

```php
<?php

namespace Tests;

use PHPUnit\Framework\TestCase;
use Qase\PHPUnitReporter\Attributes\Field;
use Qase\PHPUnitReporter\Attributes\Parameter;
use Qase\PHPUnitReporter\Attributes\QaseId;
use Qase\PHPUnitReporter\Attributes\QaseIds;
use Qase\PHPUnitReporter\Attributes\Suite;
use Qase\PHPUnitReporter\Attributes\Tags;
use Qase\PHPUnitReporter\Attributes\Title;
use Qase\PHPUnitReporter\Qase;

#[Suite('Authentication')]
class UserAuthenticationTest extends TestCase
{
    #[
        QaseId(123),
        Title('User Login with Valid Credentials'),
        Field('description', 'Tests user login with valid email and password'),
        Field('severity', 'high'),
        Parameter('username', 'test@example.com'),
        Parameter('password', 'password123')
    ]
    public function testValidLogin(): void
    {
        Qase::comment("Starting valid login test");
        
        // Test implementation
        $this->assertTrue(true);
        
        // Add screenshot
        Qase::attach('/path/to/screenshot.png');
        
        Qase::comment("Valid login test completed");
    }

    #[
        QaseIds([124, 125]),
        Title('User Login with Invalid Credentials'),
        Suite('Negative Testing'),
        Field('severity', 'medium')
    ]
    public function testInvalidLogin(): void
    {
        Qase::comment("Testing invalid login scenarios");
        
        // Test implementation
        $this->assertFalse(false);
        
        // Add multiple files
        Qase::attach([
            '/path/to/error_log.txt',
            '/path/to/validation_errors.json'
        ]);
    }

    #[Title('User Logout')]
    public function testLogout(): void
    {
        Qase::comment("Testing user logout functionality");
        
        // Test implementation
        
        // Add content attachment
        $logoutData = (object) [
            'title' => 'Logout Response',
            'content' => '{"status": "success", "message": "Logged out"}',
            'mime' => 'application/json'
        ];
        
        Qase::attach($logoutData);
    }
}
```

### Class-Level Configuration

```php
<?php

namespace Tests;

use PHPUnit\Framework\TestCase;
use Qase\PHPUnitReporter\Attributes\Field;
use Qase\PHPUnitReporter\Attributes\Suite;
use Qase\PHPUnitReporter\Attributes\Tags;

#[
    Suite('API Tests'),
    Field('environment', 'staging'),
    Field('api_version', 'v2'),
    Tags('smoke')
]
class ApiTest extends TestCase
{
    // All test methods inherit the suite, fields, and tags from class annotations

    public function testGetUser(): void
    {
        // This test will be assigned to 'API Tests' suite
        // and have environment=staging, api_version=v2 fields
        // and tags: ['smoke']
    }

    public function testCreateUser(): void
    {
        // Same inheritance applies here
    }
}
```

## Best Practices

### 1. Use Descriptive Titles

```php
// Good
#[Title('User Login with Valid Email and Password')]

// Avoid
#[Title('Test 1')]
```

### 2. Organize with Suites

```php
// Group related tests
#[Suite('Authentication')]
#[Suite('User Management')]
```

### 3. Use Meaningful Field Names

```php
#[
    Field('test_type', 'integration'),
    Field('component', 'user_management'),
    Field('priority', 'P1')
]
```

### 4. Add Comments for Complex Tests

```php
public function testComplexWorkflow(): void
{
    Qase::comment("Step 1: Initialize test data");
    // ... implementation
    
    Qase::comment("Step 2: Execute main workflow");
    // ... implementation
    
    Qase::comment("Step 3: Verify results");
    // ... implementation
}
```

### 5. Attach Relevant Files

```php
public function testWithEvidence(): void
{
    // Test implementation
    
    // Attach relevant files
    Qase::attach([
        '/path/to/request.log',
        '/path/to/response.json',
        '/path/to/screenshot.png'
    ]);
}
```

### 6. Combine Annotations Effectively

```php
use Qase\PHPUnitReporter\Attributes\Field;
use Qase\PHPUnitReporter\Attributes\Parameter;
use Qase\PHPUnitReporter\Attributes\QaseId;
use Qase\PHPUnitReporter\Attributes\Suite;
use Qase\PHPUnitReporter\Attributes\Tags;
use Qase\PHPUnitReporter\Attributes\Title;

#[
    QaseId(123),
    Title('User Login with Valid Credentials'),
    Suite('Authentication'),
    Suite('Smoke Tests'),
    Field('severity', 'high'),
    Field('priority', 'P1'),
    Tags('smoke'),
    Parameter('browser', 'chrome'),
    Parameter('environment', 'staging')
]
public function testUserLogin(): void
{
    // Test implementation
}
```

## Configuration

Make sure your `phpunit.xml` includes the Qase extension:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit bootstrap="./vendor/autoload.php">
    <extensions>
        <bootstrap class="Qase\PHPUnitReporter\QaseExtension"/>
    </extensions>
</phpunit>
```

## Running Tests

To run tests with Qase reporting:

```bash
QASE_MODE=testops ./vendor/bin/phpunit
```

For parallel execution:

```bash
QASE_MODE=testops ./vendor/bin/paratest
```
