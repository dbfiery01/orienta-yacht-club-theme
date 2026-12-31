"""ETOPO 2022 depth grid for open water that no NOAA chart covers (around
Bermuda, which NOAA doesn't chart). The build workflow fetches a subset from
NOAA's ERDDAP (ETOPO_2022_v1_15s, every 2nd point = 30 arc-seconds) as a
NetCDF-3 file. Heights in metres above sea level (negative = depth). This is a
world relief model, not a chart: shoals and reefs smaller than ~1 km are missing.
"""
import numpy as np


def load(path, box=(31.0, -78.1, 42.6, -63.0)):
    try:
        from scipy.io import netcdf_file
        f = netcdf_file(path, 'r', mmap=False)
    except Exception:                       # NetCDF-4 (the THREDDS file server tiles)
        import netCDF4
        f = netCDF4.Dataset(path)
    v = f.variables
    la = 'latitude' if 'latitude' in v else 'lat'
    lo = 'longitude' if 'longitude' in v else 'lon'
    lat = np.array(v[la][:], dtype=float)
    lon = np.array(v[lo][:], dtype=float)
    iy = np.nonzero((lat >= box[0]) & (lat <= box[2]))[0]
    ix = np.nonzero((lon >= box[1]) & (lon <= box[3]))[0]
    z = np.array(v['z'][iy[0]:iy[-1] + 1, ix[0]:ix[-1] + 1], dtype=np.float32)
    lat, lon = lat[iy[0]:iy[-1] + 1], lon[ix[0]:ix[-1] + 1]
    f.close()
    if len(lat) > 1600:                     # 15 arc-second tile: keep every 2nd point
        lat, lon, z = lat[::2], lon[::2], z[::2, ::2]
    if lat[0] > lat[-1]:
        lat, z = lat[::-1], z[::-1]
    return lat, lon, z


def sample(grid, lats, lons):
    """z at each lat (rows) x lon (cols), nearest grid point; nan outside"""
    lat, lon, z = grid
    iy = np.clip(np.round((np.asarray(lats) - lat[0]) / (lat[1] - lat[0])).astype(int), 0, len(lat) - 1)
    ix = np.clip(np.round((np.asarray(lons) - lon[0]) / (lon[1] - lon[0])).astype(int), 0, len(lon) - 1)
    return z[iy[:, None], ix[None, :]]
