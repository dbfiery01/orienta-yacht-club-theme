"""ETOPO 2022 depth grid for open water that no NOAA chart covers (around
Bermuda, which NOAA doesn't chart). The build workflow fetches a subset from
NOAA's ERDDAP (ETOPO_2022_v1_15s, every 2nd point = 30 arc-seconds) as a
NetCDF-3 file. Heights in metres above sea level (negative = depth). This is a
world relief model, not a chart: shoals and reefs smaller than ~1 km are missing.
"""
import numpy as np


def load(path):
    from scipy.io import netcdf_file
    f = netcdf_file(path, 'r', mmap=False)
    v = f.variables
    lat = np.array(v['latitude'][:], dtype=float)
    lon = np.array(v['longitude'][:], dtype=float)
    z = np.array(v['z'][:], dtype=np.float32)
    f.close()
    if lat[0] > lat[-1]:
        lat, z = lat[::-1], z[::-1]
    return lat, lon, z


def sample(grid, lats, lons):
    """z at each lat (rows) x lon (cols), nearest grid point; nan outside"""
    lat, lon, z = grid
    iy = np.clip(np.round((np.asarray(lats) - lat[0]) / (lat[1] - lat[0])).astype(int), 0, len(lat) - 1)
    ix = np.clip(np.round((np.asarray(lons) - lon[0]) / (lon[1] - lon[0])).astype(int), 0, len(lon) - 1)
    return z[iy[:, None], ix[None, :]]
