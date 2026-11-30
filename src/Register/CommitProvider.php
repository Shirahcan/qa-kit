<?php

namespace Shirahcan\QaKit\Register;

/** The commit the running code was built from, so a run records what it tested. Null when it cannot be told. */
interface CommitProvider
{
    public function commit(): ?string;
}
