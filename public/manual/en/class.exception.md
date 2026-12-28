# Exception

## Introduction

 is the base class for exceptions that can be handled during normal operation. 

## Class synopsis

```php
function Exception::__construct([string $message = ""], [int $code], [Throwable|null $previous = null])
```

```php
function Exception::getMessage(): string
```

```php
function Exception::getPrevious(): Throwable|null
```

```php
function Exception::getCode(): int
```

```php
function Exception::getFile(): string
```

```php
function Exception::getLine(): int
```

```php
function Exception::getTrace(): array
```

```php
function Exception::getTraceAsString(): string
```

```php
function Exception::__toString(): string
```

```php
function Exception::__clone(): void
```

## Properties

**`message`**
- The exception message

**`code`**
- The exception code

**`file`**
- The filename where the exception was created

**`line`**
- The line where the exception was created

**`previous`**
-  The previous [`Throwable`](class.throwable.md) in the chain, or `null`. It may be supplied by the caller or linked by PHP during stack unwinding. See [`Throwable::getPrevious`](throwable.getprevious.md). 

**`string`**
- The string representation of the stack trace

**`trace`**
- The stack trace as an array

- [Exception::__construct](exception.construct.md) — Construct the exception
- [Exception::getMessage](exception.getmessage.md) — Gets the Exception message
- [Exception::getPrevious](exception.getprevious.md) — Returns previous Throwable
- [Exception::getCode](exception.getcode.md) — Gets the Exception code
- [Exception::getFile](exception.getfile.md) — Gets the file in which the exception was created
- [Exception::getLine](exception.getline.md) — Gets the line in which the exception was created
- [Exception::getTrace](exception.gettrace.md) — Gets the stack trace
- [Exception::getTraceAsString](exception.gettraceasstring.md) — Gets the stack trace as a string
- [Exception::__toString](exception.tostring.md) — String representation of the exception
- [Exception::__clone](exception.clone.md) — Clone the exception
