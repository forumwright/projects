<?php

namespace Forumwright\Projects;

use RuntimeException;

/** The service doesn't know this account or project, or doesn't show it to everybody anymore. */
final class Gone extends RuntimeException {}
