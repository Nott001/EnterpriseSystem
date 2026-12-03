# Argon2id tuning (AUTH-01)

Target: about 250 ms for one hash on the real instance. Tune after the first release, and after every change of instance type.

1. On the host:

```bash
for m in 19456 32768 47104 65536; do for t in 2 3 4; do php -r '$s=hrtime(true); password_hash("x", PASSWORD_ARGON2ID, ["memory_cost"=>(int)$argv[1],"time_cost"=>(int)$argv[2],"threads"=>1]); printf("m=%d t=%d %d ms\n",$argv[1],$argv[2],(hrtime(true)-$s)/1e6);' $m $t; done; done
```

2. Choose the setting nearest 250 ms with the most memory, and never less than 19456 KiB with `t=2` (the OWASP minimum). Six php-fpm workers hashing at once need six times that memory; a t3.micro has 1 GB, so 65536 KiB is likely too much.
3. Set `/app/preview/app/ARGON_MEMORY_KIB` and `/app/preview/app/ARGON_TIME` (type String) in Parameter Store and deploy. Passwords are rehashed at the next login.
4. Record the numbers in `docs/reports/spec-13-aws-deployment.md`.
