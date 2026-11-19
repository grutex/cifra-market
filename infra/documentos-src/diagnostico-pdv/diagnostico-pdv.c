#include <stdlib.h>
#include <unistd.h>
#include <stdio.h>
#include <string.h>
#include <sys/personality.h>

int target;

static void disable_aslr(char **argv, char **envp)
{
  if (!(personality(0xffffffff) & ADDR_NO_RANDOMIZE))
  {
    personality(ADDR_NO_RANDOMIZE);
    execve("/proc/self/exe", argv, envp);
  }
}

void flag(void) {
  puts("ESQUENTA[\"fundo_de_caixa\":\"3dd2c3f1aa30acfb353ca9dd49a73deece3d0fa61aed4fc2ae736f547afd630c\"]");
}

void vuln(char *string)
{
  printf(string);

  if (target)
  {
    flag();
  }
}

int main(int argc, char **argv, char **envp)
{
  disable_aslr(argv, envp);
  vuln(argv[1]);
}