# Setting up a local RAWeb instance using WSL on Windows

This guide will lead you step-by-step to setup an Ubuntu virtual machine hosting RAWeb.

If you're comfortable with `docker`, you may want to set up RAWeb to run directly within your host machine instead of setting up WSL, and may only need to use the abridged instructions in the root-level README.md.

## Install WSL

Open a terminal window as Administrator.

```
> wsl --install
```

This enables WSL. You'll be asked to reboot your computer.

## Install Ubuntu

After rebooting, open a normal terminal window.

```
> wsl --install Ubuntu
```

You'll be asked to create a default user account. It defaults to your Windows account name. I prefer to change it to my github account name. After a couple more prompts, you'll end up at the ubuntu prompt.

At this point, you can proceed using the ubuntu24-desktop-vm instructions, starting at [Don't require entering password for sudo calls](https://github.com/RetroAchievements/RAWeb/blob/master/docs/guides/ubuntu24-desktop-vm.md#dont-require-entering-password-for-sudo-calls). Continue until you reach the block about installing Visual Studio Code.

#### Reopening the terminal

When asked to reopen the terminal, `exit` out of the WSL terminal to the normal Windows terminal, then:

```
> wsl ~
```

To go back to the WSL terminal.

#### Rebooting

When asked to reboot, `exit` out to the normal Windows terminal, then:

```
> wsl --shutdown
> wsl ~
```

## Install VSCode

This step is optional. You're welcome to use whichever editor that you want. I like VSCode because it has
integrated terminals which I can automate to start sail, horizon, and a mysql terminal. It also automatically
starts WSL if it's not running.

You can download the latest version of Visual Studio code from https://code.visualstudio.com/download

Install the WSL (by Microsoft) extension.

Select the Get Started with WSL option. Click "Open the Menu", then "Connect to WSL". Wait for the WSL server to be installed.

Select Open Folder from the File menu and select the source/RAWeb subfolder (your home folder should
automatically be selected).

Open Preferences > Settings. Search for Exclude Files. Add the following patterns:

```
bootstrap/cache
node_modules
storage
vendor
public/assets
public/vendor
```

#### Automatically open mysql and horizon terminals on load

Put the following in `.vscode/tasks.json`:

```
{
  // See https://go.microsoft.com/fwlink/?LinkId=733558
  // for the documentation about the tasks.json format
  "version": "2.0.0",
  "tasks": [
    {
      "label": "Start Dev Terminals",
      "dependsOn": ["MySQL Terminal", "Horizon Terminal"],
      "runOptions": { "runOn": "folderOpen" },
      "problemMatcher": []
    },
    {
      "label": "MySQL Terminal",
      "type": "shell",
      "command": "sleep 10 && mysql --port=64010 --host=127.0.0.1 -uretroachievements -pretroachievements raweb-seeded",
      "isBackground": true,
      "icon": {
        "id": "database"
      },
      "presentation": {
        "reveal": "always",
        "panel": "new"
      }
    },
    {
      "label": "Horizon Terminal",
      "type": "shell",
      "command": "vendor/bin/sail up -d && vendor/bin/sail artisan horizon",
      "isBackground": true,
      "icon": {
        "id": "layers"
      },
      "presentation": {
        "reveal": "always",
        "panel": "new"
      }
    }
  ]
}
```

Then reopen VSCode. It should tell you that it found tasks to automatically run on open, and if you allow it, it will automatically launch two additional tabs every time you open the workspace. The first tab is a mysql session so you can run queries, and the second tab starts the webserver and then runs horizon to process queued events.

## Sharing files between Windows and WSL

From wsl: The Windows hard drive(s) are mounted through `/mnt/` (i.e. `/mnt/c` is the C: drive).

From Windows: `\\wsl.localhost\` will take you to a container for each WSL instance. Opening the Ubuntu instance will take you to its root folder, so your home folder will be `\\wsl.localhost\Ubuntu\home\username`.

## Stopping WSL

WSL will continue to run in the background until you tell it to stop.

If you're using VSCode, just closing VSCode does not terminate WSL.

To stop it, in a standard terminal window:

```
wsl --shutdown
```
