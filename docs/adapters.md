# Writing an adapter

Everything technical in Fotokoha sits behind an interface in
`src/Application/Port`. A new capability is a new class in
`src/Infrastructure` that implements one of them; Domain and Application
stay untouched. This page walks through a storage adapter and lists what
to watch for with the others.

## The storage port

```php
interface FileStorage
{
    public function moveIn(string $localPath, StorageLocation $location): void;
    public function exists(StorageLocation $location): bool;
    public function delete(StorageLocation $location): void;
    public function freeSpace(): ?ByteSize;
}
```

The contract, as `LocalFileStorage` and its test show it:

- `moveIn()` puts the finished file at `$location->path()`
  (`<event>/<uploader>/<file>`) **without changing a byte** and removes
  the local file. It must refuse to overwrite: throw if something already
  lies there.
- `exists()` is how Fotokoha learns that a file was collected. It is
  called for every file whenever files are listed, so it must be cheap
  and must not answer from a stale cache.
- `delete()` of a file that is already gone is not an error.
- `freeSpace()` returns `null` when the target cannot tell; the space
  check is then skipped and only the event limit applies.
- `StorageLocation` is built from validated value objects. Use
  `path()` as it is; never build paths from other input.

## A storage adapter, step by step

1. **Create the class** in `src/Infrastructure/Storage`, `final readonly`,
   implementing `FileStorage`. If it uses a library with a new root
   namespace, add that namespace to the `Vendor` collector in
   `deptrac.yaml`.
2. **Wire it.** Services are autowired; with two implementations of the
   port, say which one is meant in `config/services.yaml`:

   ```yaml
   Fotokoha\Application\Port\FileStorage: '@Fotokoha\Infrastructure\Storage\S3FileStorage'
   ```

   Read settings from environment variables and add them, with a comment,
   to `.env`. If admins are to choose the adapter, the installer
   (`InstallSettingsType`, `InstallController`) has to ask for it.
3. **Test it** in `tests/Integration/Storage` against the real technology
   or a faithful local stand-in. Take `LocalFileStorageTest` as the list
   of behaviours to cover.
4. Run `composer check`.

### What a remote target also has to solve

`LocalFileStorage` is not the only class that knows the storage folder.
Before a remote adapter (S3, Google Drive) can work, these need a
counterpart:

- **`ManifestWriter`.** `FilesystemManifestWriter` writes `README.md` and
  the sidecars straight into the storage folder. A remote target needs
  its own writer for the same port.
- **Collection.** The model "missing means collected" assumes the admin
  takes files away. With a bucket the club keeps, nothing is ever
  missing; decide what "collected" means before writing code.
- **Time limits.** Moving a 2 GB video to another service inside one web
  request will not finish on shared hosting. `LocalFileStorage` relies on
  `rename()` on the same disk.

These are the reasons remote storage is planned for after version 1 and
is not a matter of one class.

## The other ports

| Port | Notes for a new adapter |
| --- | --- |
| `FileInspector` | Returns the detected `MediaType` or `null` to reject. Decide from content only. A virus scanner (ClamAV) would be a second inspector called after `ContentFileInspector`; write a small composite that asks both. Test with the genuine and manipulated samples in `tests/Support/SampleMedia`. |
| `ThumbnailGenerator` | Must never fail an upload: on any error, keep no preview. Previews are JPEG and are the only picture data ever served. Video previews (ffmpeg) belong here. |
| `ManifestWriter` | Gets the files currently in the folder and rewrites everything. Must not recreate a folder the admin has taken away. Escape names supplied by uploaders. Embedded metadata (exiftool) must not be added to originals; see ADR 3 in [architecture.md](architecture.md). |
| `DigestMailer` | Failures are logged and swallowed; a mail problem must not break a page request. |
| `ChunkStore` | Must survive a request that dies mid-chunk and must keep the running SHA-256. Read `FilesystemChunkStore` before changing anything here. |
| `Mutex` | `synchronized()` must exclude other requests of the same key across processes. |

For every new **port**, add a test double to `tests/Double` and wire it
in `tests/Unit/Application/ApplicationTestCase`.

## Accepted file types

The list is the parameter `app.accepted_media_types` in
`config/services.yaml`. Removing a type is a configuration change. Adding
one means teaching `ContentFileInspector` to recognise it and adding it
to the domain's `MediaType`.
