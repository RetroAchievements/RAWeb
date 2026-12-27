<?php

declare(strict_types=1);

namespace App\Platform\Enums;

enum AttachmentKind: string
{
    /** An emulator save state (eg: .state). */
    case SaveState = 'save_state';

    /** An in-game battery save (eg: .srm). */
    case BatterySave = 'battery_save';

    /** (eg: a save state zipped with its .rap file or a folder of states) */
    case Archive = 'archive';
}
